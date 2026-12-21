<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Traits\HasOfflineSync;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * خدمة إدارة فواتير المشتريات وتوريد المخزون (PurchaseService)
 * تتولى تسجيل فواتير الشراء من الموردين (شاشة 9 و 10) داخل DB::transaction مع lockForUpdate()،
 * وإنشاء دفعات الصلاحية الجديدة (product_batches) وتحديث تكلفة وسعر الاستبدال للمنتجات ورصيد المورد.
 */
class PurchaseService
{
    /**
     * حقن خدمة المخزون ومحرك الذكاء المالي الاستباقي
     */
    public function __construct(
        protected InventoryService $inventoryService,
        protected FinancialIntelligenceService $financialIntelligenceService
    ) {}

    /**
     * إنشاء فاتورة مشتريات جديدة وتوريد أصنافها للمخزون عند الاستلام
     *
     * @param array<string, mixed> $data بيانات فاتورة الشراء والأصناف
     * @param User $user المستخدم المسجل للفاتورة
     * @return Purchase الفاتورة المنشأة محمّلة ببنودها والمورد
     */
    public function createPurchase(array $data, User $user): Purchase
    {
        // منع التكرار عند المزامنة الأوفلاين عبر UUID
        if (!empty($data['uuid'])) {
            $existing = Purchase::query()
                ->with(['items.product', 'supplier', 'user', 'branch'])
                ->where('uuid', $data['uuid'])
                ->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($data, $user): Purchase {
            $storeId = (int) $user->store_id;
            $branchId = (int) ($data['branch_id'] ?? $user->branch_id);
            $status = (string) ($data['status'] ?? Purchase::STATUS_RECEIVED);
            $clientCreatedAt = !empty($data['client_created_at']) ? Carbon::parse($data['client_created_at']) : now();
            $syncedAt = now();

            $invoiceNumber = $data['invoice_number'] ?? sprintf(
                'PUR-BR%02d-%05d',
                $branchId,
                Purchase::query()->where('branch_id', $branchId)->count() + 10001
            );

            $supplier = !empty($data['supplier_id'])
                ? Supplier::query()->whereKey($data['supplier_id'])->lockForUpdate()->firstOrFail()
                : null;

            $purchase = Purchase::query()->create([
                'uuid' => $data['uuid'] ?? null,
                'store_id' => $storeId,
                'branch_id' => $branchId,
                'supplier_id' => $supplier?->id,
                'user_id' => $user->id,
                'invoice_number' => $invoiceNumber,
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
                'purchase_date' => $data['purchase_date'] ?? now()->toDateString(),
                'status' => $status,
                'payment_status' => Purchase::PAYMENT_PAID,
                'discount_amount' => round((float) ($data['discount_amount'] ?? 0), 2),
                'tax_amount' => round((float) ($data['tax_amount'] ?? 0), 2),
                'payment_method' => $data['payment_method'] ?? 'cash',
                'notes' => $data['notes'] ?? null,
                'client_created_at' => $clientCreatedAt,
                'synced_at' => $syncedAt,
                'clock_drift_seconds' => HasOfflineSync::calculateClockDriftSeconds($clientCreatedAt, $syncedAt),
            ]);

            $subtotal = 0.0;

            foreach ($data['items'] as $itemInput) {
                $product = Product::query()->whereKey($itemInput['product_id'])->lockForUpdate()->firstOrFail();
                $unit = !empty($itemInput['product_unit_id'])
                    ? ProductUnit::query()->where('product_id', $product->id)->findOrFail($itemInput['product_unit_id'])
                    : null;

                // منطق فك الوحدات التلقائي (Unit Conversion):
                // يدعم اختيار product_unit_id أو تفعيل الشراء بوحدة الشراء (use_purchase_unit) أو تمرير conversion_factor مباشرة
                $usePurchaseUnit = !empty($itemInput['use_purchase_unit']);
                $inputFactor = isset($itemInput['conversion_factor']) ? (float) $itemInput['conversion_factor'] : null;
                if ($unit !== null) {
                    $conversionFactor = max(0.001, (float) $unit->conversion_factor);
                } elseif ($inputFactor !== null && $inputFactor > 0) {
                    $conversionFactor = $inputFactor;
                } elseif ($usePurchaseUnit) {
                    $conversionFactor = max(1.0, (float) ($product->conversion_factor ?? 1.0));
                } else {
                    $conversionFactor = 1.0;
                }

                // الكمية المضافة للمخزون بالوحدة الصغرى = الكمية المشتراة × معامل التحويل (مثال: 1 كرتونة × 40 = 40 حبة)
                $quantity = round((float) $itemInput['quantity'], 3);
                $baseQuantity = round($quantity * $conversionFactor, 3);
                $costPrice = round((float) $itemInput['cost_price'], 2);
                // تكلفة الحبة الواحدة الجديدة = سعر وحدة الشراء ÷ معامل التحويل (مثال: 25,000 ÷ 40 = 625 جنيه سوداني)
                $baseUnitCost = $conversionFactor > 0 ? round($costPrice / $conversionFactor, 2) : $costPrice;
                $itemDiscount = round((float) ($itemInput['discount_amount'] ?? 0), 2);
                $itemTax = round((float) ($itemInput['tax_amount'] ?? 0), 2);
                $lineTotal = round(($quantity * $costPrice) - $itemDiscount + $itemTax, 2);

                $replacementPrice = isset($itemInput['replacement_price'])
                    ? round((float) $itemInput['replacement_price'], 2)
                    : null;
                $salePrice = isset($itemInput['sale_price'])
                    ? round((float) $itemInput['sale_price'], 2)
                    : null;

                $batch = null;
                // إذا كانت حالة الفاتورة "مستلمة"، نضيف الكمية مفكوكة لدفعات الصلاحية ونحدّث replacement_cost ونفحص الذكاء المالي
                if ($status === Purchase::STATUS_RECEIVED) {
                    $oldCostPrice = (float) $product->cost_price;
                    $oldReplacementCost = (float) ($product->replacement_cost ?? $product->replacement_price ?? $oldCostPrice);
                    $newReplacementUnitCost = $replacementPrice !== null && $conversionFactor > 0
                        ? round($replacementPrice / $conversionFactor, 2)
                        : $baseUnitCost;

                    $batch = $this->inventoryService->addStock(
                        branchId: $branchId,
                        product: $product,
                        baseQuantity: $baseQuantity,
                        costPrice: $baseUnitCost,
                        replacementPrice: $newReplacementUnitCost,
                        batchNumber: $itemInput['batch_number'] ?? null,
                        expiryDate: $itemInput['expiry_date'] ?? null,
                        movementType: StockMovement::TYPE_PURCHASE,
                        referenceType: Purchase::class,
                        referenceId: $purchase->id,
                        userId: $user->id,
                        notes: 'توريد فاتورة شراء رقم ' . $invoiceNumber,
                        clientCreatedAt: $clientCreatedAt
                    );

                    // تحديث تكلفة الاستبدال السوقية (replacement_cost و replacement_price) وأحدث تكلفة شراء على المنتج
                    $productUpdates = [
                        'cost_price' => $baseUnitCost,
                        'replacement_cost' => $newReplacementUnitCost,
                        'replacement_price' => $newReplacementUnitCost,
                    ];
                    if ($salePrice !== null) {
                        $productUpdates['sale_price'] = round($salePrice / $conversionFactor, 2);
                    }
                    $product->update($productUpdates);
                    $product->refresh();

                    // إطلاق فحص محرك الذكاء المالي الاستباقي تلقائياً عند ارتفاع التكلفة أو انضغاط هامش الربح
                    if ($newReplacementUnitCost > $oldCostPrice || $newReplacementUnitCost > $oldReplacementCost) {
                        $this->financialIntelligenceService->inspectProductAfterCostChange(
                            product: $product,
                            oldCost: min($oldCostPrice, $oldReplacementCost) > 0 ? $oldCostPrice : $oldReplacementCost,
                            newReplacementCost: $newReplacementUnitCost,
                            branchId: $branchId
                        );
                    } else {
                        $this->financialIntelligenceService->evaluateMarginCompressionForProduct($product, $branchId);
                    }
                }

                PurchaseItem::query()->create([
                    'store_id' => $storeId,
                    'purchase_id' => $purchase->id,
                    'product_id' => $product->id,
                    'product_unit_id' => $unit?->id,
                    'product_batch_id' => $batch?->id,
                    'batch_number' => $batch?->batch_number ?? ($itemInput['batch_number'] ?? null),
                    'expiry_date' => $itemInput['expiry_date'] ?? null,
                    'quantity' => $quantity,
                    'conversion_factor' => $conversionFactor,
                    'base_quantity' => $baseQuantity,
                    'cost_price' => $costPrice,
                    'sale_price' => $salePrice,
                    'replacement_price' => $replacementPrice,
                    'discount_amount' => $itemDiscount,
                    'tax_amount' => $itemTax,
                    'line_total' => $lineTotal,
                ]);

                $subtotal += $lineTotal;
            }

            $discountAmount = round((float) ($data['discount_amount'] ?? 0), 2);
            $taxAmount = round((float) ($data['tax_amount'] ?? 0), 2);
            $totalAmount = round(max(0, $subtotal - $discountAmount + $taxAmount), 2);
            $paidAmount = isset($data['paid_amount'])
                ? round(min((float) $data['paid_amount'], $totalAmount), 2)
                : $totalAmount;
            $remainingAmount = round(max(0, $totalAmount - $paidAmount), 2);

            $paymentStatus = match (true) {
                $remainingAmount <= 0 => Purchase::PAYMENT_PAID,
                $paidAmount > 0 => Purchase::PAYMENT_PARTIAL,
                default => Purchase::PAYMENT_UNPAID,
            };

            $purchase->update([
                'subtotal' => round($subtotal, 2),
                'total_amount' => $totalAmount,
                'paid_amount' => $paidAmount,
                'remaining_amount' => $remainingAmount,
                'payment_status' => $paymentStatus,
            ]);

            // زيادة رصيد المورد المستحق إذا كان هناك مبلغ متبقٍ آجل
            if ($remainingAmount > 0 && $supplier !== null) {
                $supplier->update([
                    'current_balance' => round((float) $supplier->current_balance + $remainingAmount, 2),
                ]);
            }

            AuditLog::record(
                action: 'purchase_created',
                auditable: $purchase,
                oldValues: null,
                newValues: [
                    'invoice_number' => $invoiceNumber,
                    'total_amount' => $totalAmount,
                    'payment_status' => $paymentStatus,
                ],
                metadata: ['supplier_id' => $supplier?->id],
                storeId: $storeId,
                branchId: $branchId,
                userId: $user->id
            );

            return $purchase->load(['items.product', 'items.productBatch', 'supplier', 'user', 'branch']);
        });
    }
}
