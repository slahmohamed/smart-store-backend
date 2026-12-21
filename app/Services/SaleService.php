<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Device;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Models\StoreSetting;
use App\Models\User;
use App\Traits\HasOfflineSync;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * خدمة إدارة المبيعات ونقطة البيع والمرتجعات (SaleService)
 * تدير دورة البيع الكاملة داخل DB::transaction مع قفل الصفوف lockForUpdate():
 * - منع التكرار عبر UUID (Idempotency) لدعم المزامنة أوفلاين
 * - خصم المخزون تلقائياً بنظام FEFO عبر InventoryService
 * - تثبيت سعر التكلفة وسعر الاستبدال وقت البيع في sale_items
 * - دعم الدفع المختلط (sale_payments) وتحديث رصيد العميل الآجل والوردية النشطة
 * - معالجة مرتجعات المبيعات الجزئية والكلية وإعادة الأصناف لدفعتها الأصلية
 */
class SaleService
{
    /**
     * حقن خدمة المخزون لتنفيذ خصومات FEFO وإعادة المخزون عند المرتجع
     */
    public function __construct(
        protected InventoryService $inventoryService
    ) {}

    /**
     * إنشاء فاتورة مبيعات جديدة (أونلاين أو عبر المزامنة الأوفلاين)
     *
     * @param array<string, mixed> $data بيانات الفاتورة والبنود والدفعات
     * @param User $user المستخدم الكاشير المنفذ للعملية
     * @return Sale الفاتورة المنشأة محمّلة بكافة علاقاتها
     */
    public function createSale(array $data, User $user): Sale
    {
        // 1. فحص التكرار بالـ UUID أولاً: إذا وصلت الفاتورة سابقاً نعيدها مباشرة دون تكرار الخصم
        if (!empty($data['uuid'])) {
            $existing = Sale::query()
                ->with(['items', 'payments', 'customer', 'user', 'branch'])
                ->where('uuid', $data['uuid'])
                ->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($data, $user): Sale {
            $storeId = (int) $user->store_id;
            // إلزام الكاشير بالبيع ضمن فرعه فقط
            $branchId = $user->isCashierOnly()
                ? (int) $user->branch_id
                : (int) ($data['branch_id'] ?? $user->branch_id);

            // 1.5 التحقق المسبق الصارم من كفاية المخزون (Strict Stock Validation) داخل DB::transaction مع lockForUpdate()
            // نجمع الكمية المطلوبة بالوحدة الأساسية لكل منتج (حتى لو تكرر المنتج في السلة بوحدتين مختلفتين)
            $requestedBaseByProduct = [];
            $productsCache = [];
            foreach ($data['items'] as $itemInput) {
                $prodId = (int) $itemInput['product_id'];
                $product = $productsCache[$prodId] ??= Product::query()->findOrFail($prodId);
                if (!$product->track_inventory) {
                    continue;
                }
                $unit = !empty($itemInput['product_unit_id'])
                    ? ProductUnit::query()->where('product_id', $product->id)->findOrFail($itemInput['product_unit_id'])
                    : $product->units()->where('is_default_sale', true)->first();
                $factor = $unit ? (float) $unit->conversion_factor : 1.0;
                $reqBase = round(((float) $itemInput['quantity']) * $factor, 3);
                $requestedBaseByProduct[$prodId] = round(($requestedBaseByProduct[$prodId] ?? 0.0) + $reqBase, 3);
            }

            foreach ($requestedBaseByProduct as $prodId => $totalRequiredBase) {
                $product = $productsCache[$prodId];
                $availableStock = round((float) ProductBatch::query()
                    ->availableFefo($branchId, $product->id, $product->track_expiry)
                    ->lockForUpdate()
                    ->get()
                    ->sum('remaining_quantity'), 3);

                if ($availableStock <= 0 || $availableStock < $totalRequiredBase) {
                    throw new DomainException(
                        app()->getLocale() === 'en'
                            ? "Requested quantity is not available in stock for product: {$product->name_en}"
                            : "الكمية المطلوبة غير متوفرة في المخزون للمنتج: {$product->name_ar}"
                    );
                }
            }

            $clientCreatedAt = !empty($data['client_created_at'])
                ? Carbon::parse($data['client_created_at'])
                : now();
            $syncedAt = now();
            $clockDrift = HasOfflineSync::calculateClockDriftSeconds($clientCreatedAt, $syncedAt);

            // 2. تحديد الجهاز وحجز رقم الفاتورة التسلسلي (يشمل الفرع والجهاز)
            $device = null;
            if (!empty($data['device_id'])) {
                $device = Device::query()->where('id', $data['device_id'])->first();
            } elseif (!empty($data['device_code'])) {
                $device = Device::query()
                    ->where('branch_id', $branchId)
                    ->where('device_code', $data['device_code'])
                    ->first();
            } else {
                $device = Device::query()->where('branch_id', $branchId)->where('is_active', true)->first();
            }

            if (!empty($data['invoice_number'])) {
                $invoiceNumber = (string) $data['invoice_number'];
                $sequenceNumber = (int) ($data['sequence_number'] ?? 1);
                // تحديث عداد الجهاز إذا كان التسلسل الأوفلاين أعلى من المسجل في الخادم
                if ($device !== null && $sequenceNumber > $device->last_invoice_sequence) {
                    Device::query()->whereKey($device->id)->lockForUpdate()->update([
                        'last_invoice_sequence' => $sequenceNumber,
                    ]);
                }
            } elseif ($device !== null) {
                $allocated = $device->allocateNextInvoiceNumber();
                $invoiceNumber = $allocated['invoice_number'];
                $sequenceNumber = $allocated['sequence'];
            } else {
                $sequenceNumber = Sale::query()->where('branch_id', $branchId)->count() + 1;
                $invoiceNumber = sprintf('BR%02d-WEB-%06d', $branchId, $sequenceNumber);
            }

            // 3. تحديد العميل (أو العميل النقدي الافتراضي في المتجر)
            $customer = !empty($data['customer_id'])
                ? Customer::query()->whereKey($data['customer_id'])->lockForUpdate()->firstOrFail()
                : Customer::query()->where('is_default', true)->first();

            // 4. تحديد الوردية المفتوحة المرتبطة بالعملية
            $shift = null;
            if (!empty($data['shift_id'])) {
                $shift = Shift::query()->whereKey($data['shift_id'])->lockForUpdate()->first();
            } else {
                $shift = Shift::query()
                    ->where('branch_id', $branchId)
                    ->where('user_id', $user->id)
                    ->where('status', Shift::STATUS_OPEN)
                    ->lockForUpdate()
                    ->latest('id')
                    ->first();
            }

            // 5. إنشاء سجل الفاتورة المبدئي للحصول على معرّفها وربطه بحركات المخزون
            $sale = Sale::query()->create([
                'uuid' => $data['uuid'] ?? null,
                'store_id' => $storeId,
                'branch_id' => $branchId,
                'device_id' => $device?->id,
                'shift_id' => $shift?->id,
                'user_id' => $user->id,
                'customer_id' => $customer?->id,
                'invoice_number' => $invoiceNumber,
                'sequence_number' => $sequenceNumber,
                'status' => Sale::STATUS_COMPLETED,
                'payment_status' => Sale::PAYMENT_PAID,
                'discount_type' => $data['discount_type'] ?? 'fixed',
                'discount_value' => round((float) ($data['discount_value'] ?? 0), 2),
                'notes' => $data['notes'] ?? null,
                'is_offline' => (bool) ($data['is_offline'] ?? false),
                'client_created_at' => $clientCreatedAt,
                'synced_at' => $syncedAt,
                'clock_drift_seconds' => $clockDrift,
            ]);

            // 6. معالجة كل بند في السلة مع خصم FEFO وتثبيت cost_price و replacement_price
            $subtotal = 0.0;
            $itemsTaxTotal = 0.0;
            $totalCost = 0.0;
            $totalReplacementCost = 0.0;

            foreach ($data['items'] as $itemInput) {
                $product = Product::query()->findOrFail($itemInput['product_id']);
                $unit = !empty($itemInput['product_unit_id'])
                    ? ProductUnit::query()->where('product_id', $product->id)->findOrFail($itemInput['product_unit_id'])
                    : $product->units()->where('is_default_sale', true)->first();

                $conversionFactor = $unit ? (float) $unit->conversion_factor : 1.0;
                $quantity = round((float) $itemInput['quantity'], 3);
                $baseQuantity = round($quantity * $conversionFactor, 3);

                // تحديد السعر الأصلي (قبل العرض) وتطبيق خصم العرض التلقائي إن كان نشطاً
                $officialOriginalPrice = (float) ($unit?->sale_price ?? $product->sale_price);
                $canOverridePrice = $user->can('products.edit_prices') && !$user->isCashierOnly();
                $originalPrice = ($canOverridePrice && isset($itemInput['unit_price']))
                    ? round((float) $itemInput['unit_price'], 2)
                    : $officialOriginalPrice;

                // تطبيق خصم العرض التلقائي المجدول على المنتج (discount_percent) وحفظ السعر الأصلي ومبلغ الخصم
                $activeOfferPercent = $product->active_discount_percent;
                $offerDiscountPerUnit = $activeOfferPercent > 0
                    ? round($originalPrice * ($activeOfferPercent / 100), 2)
                    : 0.0;
                $unitPrice = round(max(0.0, $originalPrice - $offerDiscountPerUnit), 2);
                $offerDiscountTotal = round($offerDiscountPerUnit * $quantity, 2);
                $manualItemDiscount = round((float) ($itemInput['discount_amount'] ?? 0), 2);
                $itemDiscount = round($offerDiscountTotal + $manualItemDiscount, 2);
                $taxRate = isset($itemInput['tax_rate']) ? (float) $itemInput['tax_rate'] : (float) $product->tax_rate;

                // خصم المخزون تلقائياً وفق FEFO مع قفل الصفوف
                $allocations = $this->inventoryService->deductFefo(
                    branchId: $branchId,
                    product: $product,
                    baseQuantity: $baseQuantity,
                    movementType: StockMovement::TYPE_SALE,
                    referenceType: Sale::class,
                    referenceId: $sale->id,
                    userId: $user->id,
                    notes: 'بيع فاتورة رقم ' . $invoiceNumber,
                    clientCreatedAt: $clientCreatedAt
                );

                // حساب متوسط التكلفة التاريخية وسعر الاستبدال الفعلي للكميات المصروفة من الدفعات
                $allocatedTotalCost = 0.0;
                $allocatedTotalReplacement = 0.0;
                foreach ($allocations as $alloc) {
                    $allocatedTotalCost += $alloc['quantity'] * $alloc['cost_price'];
                    $allocatedTotalReplacement += $alloc['quantity'] * $alloc['replacement_price'];
                }

                // تكلفة الوحدة الواحدة من وحدة البيع وتثبيت التكلفة الأصلية وتكلفة الاستبدال للوحدة الصغرى لحظة البيع
                $pinnedUnitCost = $quantity > 0 ? round($allocatedTotalCost / $quantity, 2) : (float) $product->cost_price;
                $pinnedUnitReplacement = $quantity > 0 ? round($allocatedTotalReplacement / $quantity, 2) : (float) ($product->replacement_cost ?? $product->replacement_price ?? $product->cost_price);
                $baseUnitCostAtSale = $baseQuantity > 0 ? round($allocatedTotalCost / $baseQuantity, 2) : (float) $product->cost_price;
                $marketReplacementUnitCost = (float) ($product->replacement_cost ?? $product->replacement_price ?? $baseUnitCostAtSale);
                $baseReplacementCostAtSale = round(max($baseUnitCostAtSale, $marketReplacementUnitCost), 2);

                $lineBeforeTax = round(($quantity * $unitPrice) - $manualItemDiscount, 2);
                $lineTax = round($lineBeforeTax * ($taxRate / 100), 2);
                $lineTotal = round($lineBeforeTax + $lineTax, 2);
                $lineCost = round($allocatedTotalCost, 2);
                $lineProfit = round($lineBeforeTax - $lineCost, 2);

                SaleItem::query()->create([
                    'store_id' => $storeId,
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'product_unit_id' => $unit?->id,
                    'product_batch_id' => $allocations[0]['batch_id'] ?? null,
                    'product_name_ar' => $product->name_ar,
                    'product_name_en' => $product->name_en,
                    'unit_name_ar' => $unit?->name_ar ?? $product->base_unit_ar,
                    'unit_name_en' => $unit?->name_en ?? $product->base_unit_en,
                    'conversion_factor' => $conversionFactor,
                    'quantity' => $quantity,
                    'base_quantity' => $baseQuantity,
                    'returned_quantity' => 0.000,
                    'original_price' => $originalPrice,
                    'unit_price' => $unitPrice,
                    'cost_price' => $pinnedUnitCost,
                    'cost_price_at_sale' => $baseUnitCostAtSale,
                    'replacement_price' => $pinnedUnitReplacement,
                    'replacement_cost_at_sale' => $baseReplacementCostAtSale,
                    'discount_amount' => $itemDiscount,
                    'tax_amount' => $lineTax,
                    'line_total' => $lineTotal,
                    'line_cost' => $lineCost,
                    'line_profit' => $lineProfit,
                ]);

                $subtotal += $lineBeforeTax;
                $itemsTaxTotal += $lineTax;
                $totalCost += $lineCost;
                $totalReplacementCost += round($allocatedTotalReplacement, 2);
            }

            // 7. التحقق من صلاحية apply_discount وسقف max_discount_percent ثم حساب خصم الفاتورة الكلي
            $discountValue = round((float) ($data['discount_value'] ?? 0), 2);
            if ($discountValue > 0) {
                if (!$user->hasRole('owner') && !$user->can('apply_discount')) {
                    throw new DomainException(
                        app()->getLocale() === 'en'
                            ? 'You do not have permission (apply_discount) to apply a manual discount.'
                            : 'ليس لديك صلاحية منح خصم يدوي على الفاتورة (apply_discount).'
                    );
                }

                $storeSetting = StoreSetting::query()->where('store_id', $storeId)->first();
                $maxDiscountPct = (float) ($storeSetting?->max_discount_percent ?? 100.0);
                $effectivePct = ($data['discount_type'] ?? 'fixed') === 'percentage'
                    ? $discountValue
                    : ($subtotal > 0 ? round(($discountValue / $subtotal) * 100, 2) : 0.0);

                if (!$user->hasRole('owner') && $effectivePct > $maxDiscountPct) {
                    throw new DomainException(
                        app()->getLocale() === 'en'
                            ? "Discount ({$effectivePct}%) exceeds the maximum allowed limit ({$maxDiscountPct}%)."
                            : "نسبة الخصم ({$effectivePct}%) تتجاوز السقف المسموح به في إعدادات المتجر ({$maxDiscountPct}%)."
                    );
                }
            }

            $discountAmount = ($data['discount_type'] ?? 'fixed') === 'percentage'
                ? round($subtotal * ($discountValue / 100), 2)
                : min($discountValue, $subtotal);

            $taxAmount = isset($data['tax_amount']) ? round((float) $data['tax_amount'], 2) : round($itemsTaxTotal, 2);
            $totalAmount = round(max(0, $subtotal - $discountAmount + $taxAmount), 2);

            // 8. معالجة الدفع المختلط (sale_payments) مع الحماية الصارمة ضد تكرار رقم عملية بنكك (تحويل بنكي)
            $paymentsInput = $data['payments'] ?? [];
            $actualPaid = 0.0;
            $creditAmount = 0.0;
            $shiftCashAdd = 0.0;
            $shiftBankAdd = 0.0;
            $shiftCardAdd = 0.0;
            $seenBankRefsInSale = [];

            foreach ($paymentsInput as $pay) {
                $methodType = (string) ($pay['method_type'] ?? PaymentMethod::TYPE_CASH);
                $amount = round((float) $pay['amount'], 2);
                if ($amount <= 0) {
                    continue;
                }

                $rawRef = isset($pay['reference_number']) ? trim((string) $pay['reference_number']) : null;
                $normalizedRef = null;

                // التحقق الصارم لعمليات بنكك / التحويل البنكي (إلزام رقم العملية + منع التكرار عبر الفهرس الفريد)
                if ($methodType === PaymentMethod::TYPE_BANK_TRANSFER) {
                    $normalizedRef = SalePayment::normalizeReference($rawRef);
                    if ($normalizedRef === null || strlen($normalizedRef) < 4) {
                        throw new DomainException(
                            app()->getLocale() === 'en'
                                ? 'Bank transfer (Bankak) requires a valid transaction reference number (at least 4 characters).'
                                : 'يرجى إدخال رقم عملية بنكك (رقم الإشعار لا يقل عن 4 أرقام) لإتمام الدفع بالتحويل البنكي.'
                        );
                    }

                    if (isset($seenBankRefsInSale[$normalizedRef])) {
                        throw new DomainException(
                            app()->getLocale() === 'en'
                                ? "Bankak reference number ({$rawRef}) is duplicated in the same invoice."
                                : "رقم عملية بنكك ({$rawRef}) مكرر داخل نفس الفاتورة."
                        );
                    }
                    $seenBankRefsInSale[$normalizedRef] = true;

                    // فحص سريع عبر الفهرس الفريد (store_id, normalized_reference_number) بزمن أقل من 1 مللي ثانية
                    $existingPayment = SalePayment::withoutStoreScope()
                        ->with('sale:id,invoice_number,created_at,total_amount')
                        ->where('store_id', $storeId)
                        ->where('normalized_reference_number', $normalizedRef)
                        ->first();

                    if ($existingPayment !== null) {
                        $existingInvoice = $existingPayment->sale?->invoice_number ?? ('#' . $existingPayment->sale_id);
                        $existingDate = $existingPayment->created_at?->format('Y-m-d H:i') ?? '-';
                        $existingAmt = number_format((float) $existingPayment->amount, 2);

                        // توثيق محاولة تكرار إشعار بنكك في سجل التدقيق لتنبيه المالك
                        AuditLog::record(
                            action: 'duplicate_bank_reference_blocked',
                            newValues: [
                                'attempted_reference' => $rawRef,
                                'normalized_reference' => $normalizedRef,
                                'existing_invoice_number' => $existingInvoice,
                                'existing_amount' => (float) $existingPayment->amount,
                                'existing_date' => $existingDate,
                            ],
                            storeId: $storeId,
                            branchId: $branchId,
                            userId: $user->id
                        );

                        throw new DomainException(
                            app()->getLocale() === 'en'
                                ? "Warning: Bankak reference ({$rawRef}) was already used in invoice {$existingInvoice} on {$existingDate} (amount: {$existingAmt})."
                                : "تنبيه: رقم عملية بنكك ({$rawRef}) مكرر وتم التعامل معه مسبقاً في الفاتورة رقم {$existingInvoice} بتاريخ {$existingDate} بمبلغ {$existingAmt}."
                        );
                    }
                }

                $paymentMethodId = $pay['payment_method_id'] ?? PaymentMethod::query()
                    ->where('type', $methodType)
                    ->value('id');

                SalePayment::query()->create([
                    'store_id' => $storeId,
                    'branch_id' => $branchId,
                    'sale_id' => $sale->id,
                    'shift_id' => $shift?->id,
                    'payment_method_id' => $paymentMethodId,
                    'method_type' => $methodType,
                    'amount' => $amount,
                    'reference_number' => $rawRef !== '' ? $rawRef : null,
                    'normalized_reference_number' => $normalizedRef,
                    'notes' => $pay['notes'] ?? null,
                    'client_created_at' => $clientCreatedAt,
                    'synced_at' => $syncedAt,
                ]);

                if ($methodType === PaymentMethod::TYPE_CREDIT) {
                    $creditAmount += $amount;
                } else {
                    $actualPaid += $amount;
                    match ($methodType) {
                        PaymentMethod::TYPE_CASH => $shiftCashAdd += $amount,
                        PaymentMethod::TYPE_BANK_TRANSFER, PaymentMethod::TYPE_MOBILE_WALLET => $shiftBankAdd += $amount,
                        PaymentMethod::TYPE_CARD => $shiftCardAdd += $amount,
                        default => null,
                    };
                }
            }

            // حساب الباقي المرتجع للعميل (Change) أو المبلغ الآجل المتبقي كدين
            $changeAmount = $actualPaid > $totalAmount ? round($actualPaid - $totalAmount, 2) : 0.0;
            $effectivePaid = round(min($actualPaid, $totalAmount), 2);
            $remainingAmount = round(max(0, $totalAmount - $effectivePaid), 2);

            // تعديل الإضافة النقدية للوردية بطرح الباقي المرتجع للعميل لضمان تطابق الصندوق
            $netShiftCash = round(max(0, $shiftCashAdd - $changeAmount), 2);

            $paymentStatus = match (true) {
                $remainingAmount <= 0 => Sale::PAYMENT_PAID,
                $effectivePaid > 0 => Sale::PAYMENT_PARTIAL,
                default => Sale::PAYMENT_UNPAID,
            };

            // 9. في حالة وجود مبلغ آجل (متبقي) أو دفع بطريقة آجل: منع العميل العام وإلزام عميل حقيقي (الاسم + رقم الهاتف)
            if ($remainingAmount > 0 || $creditAmount > 0) {
                $missingIdentity = $customer === null
                    || $customer->is_default
                    || trim((string) $customer->name_ar) === ''
                    || trim((string) $customer->phone) === '';

                if ($missingIdentity) {
                    $msg = app()->getLocale() === 'en'
                        ? 'Credit sale requires a registered customer with name and phone number (walk-in customer is not allowed).'
                        : 'البيع الآجل يتطلب اختيار عميل مسجّل (الاسم ورقم الهاتف) ولا يُسمح بالبيع الآجل لعميل عام.';
                    throw new DomainException($msg);
                }

                if (!$customer->canAcceptCredit($remainingAmount)) {
                    $msg = app()->getLocale() === 'en'
                        ? 'Credit sale exceeds the customer\'s allowed credit limit.'
                        : 'قيمة البيع الآجل تتجاوز سقف الائتمان المسموح لهذا العميل.';
                    throw new DomainException($msg);
                }

                if ($remainingAmount > 0) {
                    $customer->update([
                        'current_balance' => round((float) $customer->current_balance + $remainingAmount, 2),
                    ]);
                }
            }

            // 10. تحديث مجاميع الفاتورة النهائية بدقة مالية
            $profitAmount = round(($subtotal - $discountAmount) - $totalCost, 2);
            $sale->update([
                'subtotal' => round($subtotal, 2),
                'discount_amount' => $discountAmount,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'paid_amount' => round($actualPaid, 2),
                'change_amount' => $changeAmount,
                'remaining_amount' => $remainingAmount,
                'payment_status' => $paymentStatus,
                'total_cost' => round($totalCost, 2),
                'total_replacement_cost' => round($totalReplacementCost, 2),
                'profit_amount' => $profitAmount,
            ]);

            // 11. تحديث مجاميع الوردية النشطة إن وُجدت
            if ($shift !== null) {
                $shift->total_sales_cash = round((float) $shift->total_sales_cash + $netShiftCash, 2);
                $shift->total_sales_bank = round((float) $shift->total_sales_bank + $shiftBankAdd, 2);
                $shift->total_sales_card = round((float) $shift->total_sales_card + $shiftCardAdd, 2);
                $shift->total_sales_credit = round((float) $shift->total_sales_credit + $remainingAmount, 2);
                $shift->expected_cash = $shift->computeExpectedCash();
                $shift->save();
            }

            // 12. توثيق العملية في سجل التدقيق
            AuditLog::record(
                action: 'sale_created',
                auditable: $sale,
                oldValues: null,
                newValues: [
                    'invoice_number' => $sale->invoice_number,
                    'total_amount' => (float) $sale->total_amount,
                    'payment_status' => $sale->payment_status,
                ],
                metadata: [
                    'is_offline' => $sale->is_offline,
                    'clock_drift_seconds' => $clockDrift,
                ],
                storeId: $storeId,
                branchId: $branchId,
                userId: $user->id
            );

            return $sale->load(['items', 'payments.paymentMethod', 'customer', 'user', 'branch']);
        });
    }

    /**
     * فحص سريع ومفهرس (O(log N) < 1ms) لرقم عملية بنكك قبل حفظ الفاتورة
     * يُستدعى مرة واحدة فقط عند ضغط زر إتمام البيع (وليس أثناء الكتابة) لحماية موارد السيرفر.
     *
     * @param string $rawReference رقم العملية المدخل
     * @param User $user المستخدم الحالي
     * @return array<string, mixed>
     */
    public function checkBankReference(string $rawReference, User $user): array
    {
        $normalized = SalePayment::normalizeReference($rawReference);
        if ($normalized === null || strlen($normalized) < 4) {
            return [
                'is_duplicate' => false,
                'normalized_reference' => $normalized,
                'message' => null,
            ];
        }

        $storeId = (int) $user->store_id;
        $existing = SalePayment::withoutStoreScope()
            ->with('sale:id,invoice_number,created_at,total_amount')
            ->where('store_id', $storeId)
            ->where('normalized_reference_number', $normalized)
            ->first();

        if ($existing === null) {
            return [
                'is_duplicate' => false,
                'normalized_reference' => $normalized,
                'message' => null,
            ];
        }

        $invoiceNumber = $existing->sale?->invoice_number ?? ('#' . $existing->sale_id);
        $usedAt = $existing->created_at?->format('Y-m-d H:i') ?? '-';
        $amtFormatted = number_format((float) $existing->amount, 2);

        AuditLog::record(
            action: 'duplicate_bank_reference_blocked',
            newValues: [
                'attempted_reference' => trim($rawReference),
                'normalized_reference' => $normalized,
                'existing_invoice_number' => $invoiceNumber,
                'existing_amount' => (float) $existing->amount,
                'existing_date' => $usedAt,
            ],
            storeId: $storeId,
            branchId: (int) $user->branch_id,
            userId: $user->id
        );

        return [
            'is_duplicate' => true,
            'normalized_reference' => $normalized,
            'reference_number' => $existing->reference_number ?? trim($rawReference),
            'invoice_number' => $invoiceNumber,
            'amount' => (float) $existing->amount,
            'used_at' => $existing->created_at?->toIso8601String(),
            'used_at_formatted' => $usedAt,
            'message' => app()->getLocale() === 'en'
                ? "Warning: Bankak reference ({$rawReference}) was already used in invoice {$invoiceNumber} on {$usedAt} (amount: {$amtFormatted})."
                : "تنبيه: رقم عملية بنكك ({$rawReference}) مكرر وتم التعامل معه مسبقاً في الفاتورة رقم {$invoiceNumber} بتاريخ {$usedAt} بمبلغ {$amtFormatted}.",
        ];
    }

    /**
     * تنفيذ مرتجع مبيعات (جزئي أو كلي) مع إعادة الأصناف لدفعتها الأصلية وتحديث رصيد العميل والوردية
     *
     * @param Sale $sale فاتورة البيع الأصلية
     * @param array<string, mixed> $data بيانات المرتجع والأصناف المرتجعة
     * @param User $user المستخدم المنفذ
     * @return SaleReturn مستند المرتجع المنشأ
     */
    public function createReturn(Sale $sale, array $data, User $user): SaleReturn
    {
        // فحص التكرار بالـ UUID لدعم العمل أوفلاين
        if (!empty($data['uuid'])) {
            $existing = SaleReturn::query()->with(['items', 'sale'])->where('uuid', $data['uuid'])->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($sale, $data, $user): SaleReturn {
            $lockedSale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if ($lockedSale->status === Sale::STATUS_VOIDED) {
                throw new DomainException(
                    app()->getLocale() === 'en'
                        ? 'Cannot return items from a voided invoice.'
                        : 'لا يمكن عمل مرتجع لفاتورة ملغاة مسبقاً.'
                );
            }

            $storeId = (int) $user->store_id;
            $branchId = (int) $lockedSale->branch_id;
            $restock = (bool) ($data['restock_inventory'] ?? true);
            $refundMethod = (string) ($data['refund_method'] ?? SaleReturn::REFUND_CASH);
            $clientCreatedAt = !empty($data['client_created_at']) ? Carbon::parse($data['client_created_at']) : now();
            $syncedAt = now();

            $returnNumber = $data['return_number'] ?? sprintf(
                'RET-BR%02d-%06d',
                $branchId,
                SaleReturn::query()->where('branch_id', $branchId)->count() + 1
            );

            $shift = Shift::query()
                ->where('branch_id', $branchId)
                ->where('user_id', $user->id)
                ->where('status', Shift::STATUS_OPEN)
                ->lockForUpdate()
                ->latest('id')
                ->first();

            $saleReturn = SaleReturn::query()->create([
                'uuid' => $data['uuid'] ?? null,
                'store_id' => $storeId,
                'branch_id' => $branchId,
                'device_id' => $data['device_id'] ?? $lockedSale->device_id,
                'shift_id' => $shift?->id,
                'sale_id' => $lockedSale->id,
                'user_id' => $user->id,
                'customer_id' => $lockedSale->customer_id,
                'return_number' => $returnNumber,
                'reason' => $data['reason'] ?? null,
                'refund_method' => $refundMethod,
                'restock_inventory' => $restock,
                'status' => SaleReturn::STATUS_COMPLETED,
                'client_created_at' => $clientCreatedAt,
                'synced_at' => $syncedAt,
                'clock_drift_seconds' => HasOfflineSync::calculateClockDriftSeconds($clientCreatedAt, $syncedAt),
            ]);

            $totalReturnAmount = 0.0;

            foreach ($data['items'] as $retItem) {
                $saleItem = SaleItem::query()
                    ->where('sale_id', $lockedSale->id)
                    ->whereKey($retItem['sale_item_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $qty = round((float) $retItem['quantity'], 3);
                $returnable = $saleItem->returnable_quantity;

                if ($qty <= 0 || $qty > $returnable) {
                    throw new DomainException(
                        app()->getLocale() === 'en'
                            ? "Return quantity ({$qty}) exceeds returnable quantity ({$returnable})."
                            : "الكمية المطلوب إرجاعها ({$qty}) تتجاوز الكمية القابلة للإرجاع ({$returnable})."
                    );
                }

                $baseQty = round($qty * (float) $saleItem->conversion_factor, 3);
                $lineTotal = round($qty * (float) $saleItem->unit_price, 2);

                // تحديث الكمية المرتجعة في بند الفاتورة الأصلي
                $saleItem->update([
                    'returned_quantity' => round((float) $saleItem->returned_quantity + $qty, 3),
                ]);

                // إعادة الكمية المرتجعة للدفعة الأصلية في المخزون إذا لم تكن بضاعة تالفة
                if ($restock) {
                    $product = Product::query()->findOrFail($saleItem->product_id);
                    $this->inventoryService->addStock(
                        branchId: $branchId,
                        product: $product,
                        baseQuantity: $baseQty,
                        costPrice: (float) $saleItem->cost_price,
                        replacementPrice: (float) $saleItem->replacement_price,
                        movementType: StockMovement::TYPE_SALE_RETURN,
                        referenceType: SaleReturn::class,
                        referenceId: $saleReturn->id,
                        userId: $user->id,
                        notes: 'إرجاع مبيعات - إشعار رقم ' . $returnNumber,
                        existingBatchId: $saleItem->product_batch_id,
                        clientCreatedAt: $clientCreatedAt
                    );
                }

                SaleReturnItem::query()->create([
                    'store_id' => $storeId,
                    'sale_return_id' => $saleReturn->id,
                    'sale_item_id' => $saleItem->id,
                    'product_id' => $saleItem->product_id,
                    'product_unit_id' => $saleItem->product_unit_id,
                    'product_batch_id' => $saleItem->product_batch_id,
                    'quantity' => $qty,
                    'base_quantity' => $baseQty,
                    'unit_price' => (float) $saleItem->unit_price,
                    'cost_price' => (float) $saleItem->cost_price,
                    'line_total' => $lineTotal,
                    'restocked' => $restock,
                ]);

                $totalReturnAmount += $lineTotal;
            }

            $totalReturnAmount = round($totalReturnAmount, 2);
            $saleReturn->update([
                'total_amount' => $totalReturnAmount,
                'refunded_amount' => $totalReturnAmount,
            ]);

            // تحديث حالة الفاتورة الأصلية (مرتجع كلي أو جزئي)
            $allReturned = $lockedSale->items()->whereRaw('returned_quantity < quantity')->doesntExist();
            $lockedSale->update([
                'status' => $allReturned ? Sale::STATUS_RETURNED : Sale::STATUS_PARTIALLY_RETURNED,
            ]);

            // تعديل رصيد العميل الآجل إذا كان الاسترداد بخصم من الدين
            if ($refundMethod === SaleReturn::REFUND_CREDIT_ADJUSTMENT && $lockedSale->customer_id !== null) {
                $customer = Customer::query()->whereKey($lockedSale->customer_id)->lockForUpdate()->first();
                if ($customer !== null) {
                    $customer->update([
                        'current_balance' => round(max(0, (float) $customer->current_balance - $totalReturnAmount), 2),
                    ]);
                }
            }

            // خصم المرتجع النقدي من النقدية المتوقعة للوردية النشطة
            if ($shift !== null && $refundMethod === SaleReturn::REFUND_CASH) {
                $shift->total_returns = round((float) $shift->total_returns + $totalReturnAmount, 2);
                $shift->expected_cash = $shift->computeExpectedCash();
                $shift->save();
            }

            AuditLog::record(
                action: 'sale_returned',
                auditable: $saleReturn,
                oldValues: ['sale_status' => $sale->status],
                newValues: ['return_number' => $returnNumber, 'total_amount' => $totalReturnAmount, 'refund_method' => $refundMethod],
                metadata: ['sale_id' => $lockedSale->id],
                storeId: $storeId,
                branchId: $branchId,
                userId: $user->id
            );

            return $saleReturn->load(['items.product', 'sale', 'user']);
        });
    }
}
