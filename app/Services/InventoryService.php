<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BranchProduct;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockMovement;
use App\Models\StoreSetting;
use App\Models\User;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * خدمة إدارة المخزون والدفعات بنظام FEFO (InventoryService)
 * تتولى كافة عمليات الخصم التلقائي للأقرب انتهاءً (First Expired, First Out)،
 * والإضافة من المشتريات، والتسوية الجردية اليدوية مع قفل الصفوف lockForUpdate() داخل DB::transaction
 * وتسجيل stock_before و stock_after في كل حركة مخزنية بدقة DECIMAL(15, 2).
 */
class InventoryService
{
    /**
     * خصم كمية بالوحدة الأساسية من دفعات المنتج في فرع محدد وفق نظام FEFO التلقائي
     * تقوم بقفل الدفعات بـ lockForUpdate() لمنع البيع على المكشوف عند التزامن،
     * وتُرجع قائمة الدفعات المصروف منها مع التكلفة الفعلية وسعر الاستبدال لكل جزء.
     *
     * @param int $branchId معرّف الفرع
     * @param Product $product كائن المنتج
     * @param float $baseQuantity الكمية المطلوب خصمها بالوحدة الأساسية
     * @param string $movementType نوع الحركة (مثل sale أو adjustment_out أو damage)
     * @param string|null $referenceType كلاس المستند المرجعي (مثل App\Models\Sale)
     * @param int|null $referenceId معرّف المستند المرجعي
     * @param int|null $userId معرّف المستخدم المنفذ
     * @param string|null $notes ملاحظات الحركة
     * @param CarbonInterface|null $clientCreatedAt توقيت إنشاء العملية في جهاز العميل (أوفلاين)
     * @return list<array{batch_id: int|null, quantity: float, cost_price: float, replacement_price: float}>
     */
    public function deductFefo(
        int $branchId,
        Product $product,
        float $baseQuantity,
        string $movementType = StockMovement::TYPE_SALE,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?int $userId = null,
        ?string $notes = null,
        ?CarbonInterface $clientCreatedAt = null
    ): array {
        // إذا كان المنتج لا يتتبع المخزون (مثلاً منتج خدمي)، نعيد تخصيصاً مباشراً بتكلفته الافتراضية دون خصم دفعات
        if (!$product->track_inventory) {
            return [[
                'batch_id' => null,
                'quantity' => round($baseQuantity, 3),
                'cost_price' => (float) $product->cost_price,
                'replacement_price' => (float) ($product->replacement_price ?? $product->cost_price),
            ]];
        }

        return DB::transaction(function () use (
            $branchId,
            $product,
            $baseQuantity,
            $movementType,
            $referenceType,
            $referenceId,
            $userId,
            $notes,
            $clientCreatedAt
        ): array {
            // 1. قفل جميع الدفعات الصالحة والمتاحة للمنتج في الفرع بترتيب FEFO (الأقرب انتهاءً أولاً)
            $batches = ProductBatch::query()
                ->availableFefo($branchId, $product->id, $product->track_expiry)
                ->lockForUpdate()
                ->get();

            // حساب إجمالي الرصيد الحالي للمنتج في الفرع قبل البدء في الخصم لتسجيل stock_before بدقة
            $runningBranchStock = round((float) $batches->sum('remaining_quantity'), 2);

            // منع البيع بالسالب بشكل صارم تماماً في عمليات المبيعات (Strict Stock Validation)
            $setting = StoreSetting::query()->where('store_id', $product->store_id)->first();
            $allowNegative = $movementType === StockMovement::TYPE_SALE
                ? false
                : (bool) ($setting?->allow_negative_stock ?? false);

            // التحقق الصارم من أن الكمية المتوفرة أكبر من الصفر وأكبر من أو تساوي الكمية المطلوبة
            if (($runningBranchStock <= 0 || $runningBranchStock < $baseQuantity) && !$allowNegative) {
                $message = app()->getLocale() === 'en'
                    ? "Requested quantity is not available in stock for product: {$product->name_en} (Available: {$runningBranchStock}, Requested: {$baseQuantity})."
                    : "الكمية المطلوبة غير متوفرة في المخزون للمنتج: {$product->name_ar}";

                throw new DomainException($message);
            }

            $remainingToDeduct = round($baseQuantity, 3);
            $allocations = [];

            // 2. المرور على الدفعات بالترتيب (الأقرب انتهاءً أولاً) وخصم الكمية تدريجياً
            foreach ($batches as $batch) {
                if ($remainingToDeduct <= 0) {
                    break;
                }

                $batchAvailable = (float) $batch->remaining_quantity;
                if ($batchAvailable <= 0) {
                    continue;
                }

                $deductQty = round(min($batchAvailable, $remainingToDeduct), 3);
                $newBatchRemaining = round($batchAvailable - $deductQty, 3);

                // تحديث رصيد الدفعة المقفولة
                $batch->update(['remaining_quantity' => $newBatchRemaining]);

                // حساب المخزون قبل وبعد هذه الحركة على مستوى الفرع بدقة DECIMAL(15, 2)
                $stockBefore = $runningBranchStock;
                $stockAfter = round($runningBranchStock - $deductQty, 2);
                $runningBranchStock = $stockAfter;

                // توثيق حركة المخزون فوراً
                StockMovement::query()->create([
                    'store_id' => $product->store_id,
                    'branch_id' => $branchId,
                    'product_id' => $product->id,
                    'product_batch_id' => $batch->id,
                    'user_id' => $userId,
                    'type' => $movementType,
                    'quantity_change' => -$deductQty,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                    'unit_cost' => (float) $batch->cost_price,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'notes' => $notes,
                    'client_created_at' => $clientCreatedAt ?? now(),
                    'synced_at' => now(),
                ]);

                // حفظ تفاصيل الدفعة لتثبيت التكلفة وسعر الاستبدال في سطر الفاتورة
                $allocations[] = [
                    'batch_id' => $batch->id,
                    'quantity' => $deductQty,
                    'cost_price' => (float) $batch->cost_price,
                    'replacement_price' => (float) ($batch->replacement_price ?: ($product->replacement_price ?? $batch->cost_price)),
                ];

                $remainingToDeduct = round($remainingToDeduct - $deductQty, 3);
            }

            // 3. في حال السماح بالمخزون السالب وتبقى كمية غير مغطاة، ننشئ أو نخصم من دفعة سالبة افتراضية
            if ($remainingToDeduct > 0 && $allowNegative) {
                $fallbackBatch = ProductBatch::query()
                    ->where('branch_id', $branchId)
                    ->where('product_id', $product->id)
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                if ($fallbackBatch === null) {
                    $fallbackBatch = ProductBatch::query()->create([
                        'store_id' => $product->store_id,
                        'branch_id' => $branchId,
                        'product_id' => $product->id,
                        'batch_number' => 'NEG-' . $product->id . '-' . now()->format('Ymd'),
                        'initial_quantity' => 0,
                        'remaining_quantity' => -$remainingToDeduct,
                        'cost_price' => (float) $product->cost_price,
                        'replacement_price' => (float) ($product->replacement_price ?? $product->cost_price),
                        'received_at' => now(),
                        'is_active' => true,
                    ]);
                } else {
                    $fallbackBatch->update([
                        'remaining_quantity' => round((float) $fallbackBatch->remaining_quantity - $remainingToDeduct, 3),
                    ]);
                }

                $stockBefore = $runningBranchStock;
                $stockAfter = round($runningBranchStock - $remainingToDeduct, 2);

                StockMovement::query()->create([
                    'store_id' => $product->store_id,
                    'branch_id' => $branchId,
                    'product_id' => $product->id,
                    'product_batch_id' => $fallbackBatch->id,
                    'user_id' => $userId,
                    'type' => $movementType,
                    'quantity_change' => -$remainingToDeduct,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                    'unit_cost' => (float) $product->cost_price,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'notes' => ($notes ? $notes . ' - ' : '') . 'خصم بمخزون سالب مسموح',
                    'client_created_at' => $clientCreatedAt ?? now(),
                    'synced_at' => now(),
                ]);

                $allocations[] = [
                    'batch_id' => $fallbackBatch->id,
                    'quantity' => $remainingToDeduct,
                    'cost_price' => (float) $product->cost_price,
                    'replacement_price' => (float) ($product->replacement_price ?? $product->cost_price),
                ];
            }

            // مزامنة رصيد جدول branch_products للفرع تلقائياً بعد الخصم
            $this->syncBranchProductStock((int) $product->store_id, $branchId, $product);

            return $allocations;
        });
    }

    /**
     * إضافة كمية إلى مخزون الفرع (عند الشراء، الرصيد الافتتاحي، المرتجع، أو تسوية الإضافة)
     * تنشئ دفعة جديدة أو تزيد دفعة قائمة مع قفل الصفوف lockForUpdate() وتوثيق stock_before و stock_after.
     *
     * @param int $branchId معرّف الفرع
     * @param Product $product كائن المنتج
     * @param float $baseQuantity الكمية المضافة بالوحدة الأساسية
     * @param float $costPrice تكلفة الوحدة الأساسية
     * @param float|null $replacementPrice سعر الاستبدال
     * @param string|null $batchNumber رقم الدفعة (يُولّد تلقائياً عند فراغه)
     * @param string|null $expiryDate تاريخ انتهاء الصلاحية (Y-m-d)
     * @param string $movementType نوع حركة المخزون
     * @param string|null $referenceType كلاس المستند المرجعي
     * @param int|null $referenceId معرّف المستند المرجعي
     * @param int|null $userId معرّف المستخدم المنفذ
     * @param string|null $notes ملاحظات
     * @param int|null $existingBatchId معرّف دفعة محددة لإعادة المخزون إليها (مثل حالات المرتجع)
     * @param CarbonInterface|null $clientCreatedAt وقت الإنشاء من جهاز العميل
     * @return ProductBatch الدفعة المنشأة أو المحدثة
     */
    public function addStock(
        int $branchId,
        Product $product,
        float $baseQuantity,
        float $costPrice,
        ?float $replacementPrice = null,
        ?string $batchNumber = null,
        ?string $expiryDate = null,
        string $movementType = StockMovement::TYPE_PURCHASE,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?int $userId = null,
        ?string $notes = null,
        ?int $existingBatchId = null,
        ?CarbonInterface $clientCreatedAt = null,
        ?string $manufactureDate = null,
        int $alertBeforeDays = 60
    ): ProductBatch {
        return DB::transaction(function () use (
            $branchId,
            $product,
            $baseQuantity,
            $costPrice,
            $replacementPrice,
            $batchNumber,
            $expiryDate,
            $movementType,
            $referenceType,
            $referenceId,
            $userId,
            $notes,
            $existingBatchId,
            $clientCreatedAt,
            $manufactureDate,
            $alertBeforeDays
        ): ProductBatch {
            // حساب الرصيد الكلي للمنتج في الفرع قبل الإضافة مع قفل الدفعات
            $stockBefore = round((float) ProductBatch::query()
                ->where('branch_id', $branchId)
                ->where('product_id', $product->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->sum('remaining_quantity'), 2);

            $effectiveReplacement = $replacementPrice ?? ($product->replacement_price !== null ? (float) $product->replacement_price : $costPrice);
            $batch = null;

            // البحث عن الدفعة المستهدفة بالمعرّف أو برقم الدفعة داخل الفرع
            if ($existingBatchId !== null) {
                $batch = ProductBatch::query()
                    ->where('id', $existingBatchId)
                    ->where('branch_id', $branchId)
                    ->where('product_id', $product->id)
                    ->lockForUpdate()
                    ->first();
            }

            if ($batch === null && !empty($batchNumber)) {
                $batch = ProductBatch::query()
                    ->where('branch_id', $branchId)
                    ->where('product_id', $product->id)
                    ->where('batch_number', $batchNumber)
                    ->lockForUpdate()
                    ->first();
            }

            if ($batch !== null) {
                // تحديث رصيد الدفعة القائمة مع زيادة الكمية المتبقية
                $batch->update([
                    'remaining_quantity' => round((float) $batch->remaining_quantity + $baseQuantity, 3),
                    'initial_quantity' => $movementType === StockMovement::TYPE_PURCHASE
                        ? round((float) $batch->initial_quantity + $baseQuantity, 3)
                        : $batch->initial_quantity,
                    'cost_price' => $costPrice,
                    'replacement_price' => $effectiveReplacement,
                    'manufacture_date' => $manufactureDate ?? $batch->manufacture_date,
                    'expiry_date' => $expiryDate ?? $batch->expiry_date,
                    'alert_before_days' => $alertBeforeDays > 0 ? $alertBeforeDays : ($batch->alert_before_days ?: 60),
                    'is_active' => true,
                ]);
            } else {
                // إنشاء دفعة صلاحية جديدة للفرع
                $generatedBatchNumber = $batchNumber ?: sprintf(
                    'BCH-%d-%s-%03d',
                    $product->id,
                    now()->format('YmdHis'),
                    random_int(100, 999)
                );

                $batch = ProductBatch::query()->create([
                    'store_id' => $product->store_id,
                    'branch_id' => $branchId,
                    'product_id' => $product->id,
                    'batch_number' => $generatedBatchNumber,
                    'manufacture_date' => $manufactureDate,
                    'expiry_date' => $expiryDate,
                    'alert_before_days' => $alertBeforeDays > 0 ? $alertBeforeDays : 60,
                    'initial_quantity' => round($baseQuantity, 3),
                    'remaining_quantity' => round($baseQuantity, 3),
                    'cost_price' => $costPrice,
                    'replacement_price' => $effectiveReplacement,
                    'received_at' => now(),
                    'is_active' => true,
                ]);
            }

            $stockAfter = round($stockBefore + $baseQuantity, 2);

            // توثيق حركة المخزون مع stock_before و stock_after
            StockMovement::query()->create([
                'store_id' => $product->store_id,
                'branch_id' => $branchId,
                'product_id' => $product->id,
                'product_batch_id' => $batch->id,
                'user_id' => $userId,
                'type' => $movementType,
                'quantity_change' => round($baseQuantity, 3),
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'unit_cost' => $costPrice,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'notes' => $notes,
                'client_created_at' => $clientCreatedAt ?? now(),
                'synced_at' => now(),
            ]);

            // مزامنة رصيد جدول branch_products للفرع تلقائياً بعد الإضافة
            $this->syncBranchProductStock((int) $product->store_id, $branchId, $product);

            return $batch;
        });
    }

    /**
     * مزامنة رصيد المنتج داخل جدول branch_products انطلاقاً من إجمالي دفعات الفرع النشطة
     * تضمن تطابقاً دائماً 100% بين دفعات الصلاحية FEFO ورصيد الفرع السريع.
     *
     * @param int $storeId معرّف المتجر
     * @param int $branchId معرّف الفرع
     * @param Product $product كائن المنتج
     * @return BranchProduct
     */
    public function syncBranchProductStock(int $storeId, int $branchId, Product $product): BranchProduct
    {
        $totalQty = round((float) ProductBatch::query()
            ->where('branch_id', $branchId)
            ->where('product_id', $product->id)
            ->where('is_active', true)
            ->sum('remaining_quantity'), 3);

        return BranchProduct::withoutStoreScope()->updateOrCreate(
            [
                'branch_id' => $branchId,
                'product_id' => $product->id,
            ],
            [
                'store_id' => $storeId,
                'stock_quantity' => $totalQty,
                'min_stock_alert' => (float) ($product->min_stock_level ?? 0),
            ]
        );
    }

    /**
     * تنفيذ تعديل جردي يدوي للمخزون (إضافة، خصم، أو إتلاف) مع تسجيل التدقيق الرقابي
     *
     * @param array<string, mixed> $data بيانات التسوية
     * @param User $user المستخدم المنفذ
     * @return StockMovement آخر حركة مخزنية مسجلة
     */
    public function adjustStock(array $data, User $user): StockMovement
    {
        return DB::transaction(function () use ($data, $user): StockMovement {
            $branchId = (int) ($data['branch_id'] ?? $user->branch_id);
            $product = Product::query()->findOrFail($data['product_id']);
            $quantity = round((float) $data['quantity'], 3);
            $type = (string) $data['type']; // adjustment_in, adjustment_out, damage
            $notes = $data['notes'] ?? null;

            $stockBefore = round($product->availableStock($branchId), 2);

            if ($type === StockMovement::TYPE_ADJUSTMENT_IN) {
                $this->addStock(
                    branchId: $branchId,
                    product: $product,
                    baseQuantity: $quantity,
                    costPrice: (float) ($data['unit_cost'] ?? $product->cost_price),
                    replacementPrice: $product->replacement_price !== null ? (float) $product->replacement_price : null,
                    batchNumber: $data['batch_number'] ?? null,
                    expiryDate: $data['expiry_date'] ?? null,
                    movementType: StockMovement::TYPE_ADJUSTMENT_IN,
                    userId: $user->id,
                    notes: $notes ?? 'تعديل مخزون بالزيادة',
                    manufactureDate: $data['manufacture_date'] ?? null,
                    alertBeforeDays: (int) ($data['alert_before_days'] ?? 60)
                );
            } else {
                $this->deductFefo(
                    branchId: $branchId,
                    product: $product,
                    baseQuantity: $quantity,
                    movementType: $type,
                    userId: $user->id,
                    notes: $notes ?? ($type === StockMovement::TYPE_DAMAGE ? 'تسجيل بضاعة تالفة' : 'تعديل مخزون بالنقصان')
                );
            }

            $stockAfter = round($product->availableStock($branchId), 2);

            // تسجيل الحدث في سجل التدقيق الشامل (AuditLog)
            AuditLog::record(
                action: 'stock_adjusted',
                auditable: $product,
                oldValues: ['stock' => $stockBefore],
                newValues: ['stock' => $stockAfter, 'type' => $type, 'quantity' => $quantity],
                metadata: ['branch_id' => $branchId, 'notes' => $notes],
                storeId: $user->store_id,
                branchId: $branchId,
                userId: $user->id
            );

            $latestMovement = StockMovement::query()
                ->where('branch_id', $branchId)
                ->where('product_id', $product->id)
                ->latest('id')
                ->firstOrFail();

            // تثبيت UUID التسوية الأوفلاين على حركة المخزون لمنع التكرار عند إعادة المزامنة
            if (!empty($data['uuid']) && $latestMovement->uuid !== $data['uuid']) {
                $latestMovement->update(['uuid' => $data['uuid']]);
            }

            return $latestMovement;
        });
    }

    /**
     * جلب ملخص شاشة المخزون (شاشة 5): قيمة المخزون، إجمالي المنتجات، منخفضة المخزون، نافدة المخزون، وقريبة الانتهاء
     *
     * @param int|null $branchId معرّف الفرع (أو كل فروع المتجر)
     * @return array<string, mixed>
     */
    public function getInventorySummary(?int $branchId = null): array
    {
        $batchQuery = ProductBatch::query()
            ->where('is_active', true)
            ->where('remaining_quantity', '>', 0);

        if ($branchId !== null) {
            $batchQuery->where('branch_id', $branchId);
        }

        $batches = $batchQuery->with('product:id,replacement_price,cost_price')->get();

        // حساب قيمة المخزون بالتكلفة التاريخية وبسعر الاستبدال
        $historicalValue = 0.0;
        $replacementValue = 0.0;
        $stockByProduct = [];

        foreach ($batches as $batch) {
            $qty = (float) $batch->remaining_quantity;
            $cost = (float) $batch->cost_price;
            $rep = (float) ($batch->replacement_price ?: ($batch->product?->replacement_price ?? $cost));

            $historicalValue += $qty * $cost;
            $replacementValue += $qty * $rep;
            $stockByProduct[$batch->product_id] = ($stockByProduct[$batch->product_id] ?? 0.0) + $qty;
        }

        $products = Product::query()
            ->where('is_active', true)
            ->where('track_inventory', true)
            ->get(['id', 'min_stock_level']);

        $lowStockCount = 0;
        $outOfStockCount = 0;

        foreach ($products as $prod) {
            $qty = $stockByProduct[$prod->id] ?? 0.0;
            if ($qty <= 0) {
                $outOfStockCount++;
            } elseif ($qty <= (float) $prod->min_stock_level) {
                $lowStockCount++;
            }
        }

        // جلب عدد الدفعات القريبة من انتهاء الصلاحية حسب إعدادات المتجر
        $alertDays = (int) (StoreSetting::query()->value('expiry_alert_days') ?? 30);
        $expiringQuery = ProductBatch::query()->expiringSoon($alertDays);
        if ($branchId !== null) {
            $expiringQuery->where('branch_id', $branchId);
        }

        return [
            'inventory_value' => round($replacementValue, 2),
            'historical_cost_value' => round($historicalValue, 2),
            'replacement_value' => round($replacementValue, 2),
            'total_products' => $products->count(),
            'low_stock_count' => $lowStockCount,
            'out_of_stock_count' => $outOfStockCount,
            'expiring_soon_count' => $expiringQuery->count(),
        ];
    }

    /**
     * جلب قوائم تنبيهات المخزون (شاشة 14): منخفضة المخزون، نافدة المخزون، وقريبة انتهاء الصلاحية
     *
     * @param int|null $branchId معرّف الفرع اختيارياً
     * @return array<string, mixed>
     */
    public function getStockAlerts(?int $branchId = null): array
    {
        $batchTotals = ProductBatch::query()
            ->selectRaw('product_id, SUM(remaining_quantity) as total_qty')
            ->where('is_active', true)
            ->where('remaining_quantity', '>', 0)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->groupBy('product_id')
            ->pluck('total_qty', 'product_id');

        $products = Product::query()
            ->with('category:id,name_ar,name_en')
            ->where('is_active', true)
            ->where('track_inventory', true)
            ->get();

        $lowStock = [];
        $outOfStock = [];

        foreach ($products as $product) {
            $currentQty = round((float) ($batchTotals[$product->id] ?? 0.0), 2);
            $minLevel = round((float) $product->min_stock_level, 2);

            $entry = [
                'product_id' => $product->id,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'name_ar' => $product->name_ar,
                'name_en' => $product->name_en,
                'localized_name' => $product->localized_name,
                'current_stock' => $currentQty,
                'min_stock_level' => $minLevel,
                'sale_price' => (float) $product->sale_price,
                'category_name' => $product->category?->localized_name,
            ];

            if ($currentQty <= 0) {
                $outOfStock[] = $entry;
            } elseif ($currentQty <= $minLevel) {
                $lowStock[] = $entry;
            }
        }

        // جلب الدفعات القريبة من انتهاء الصلاحية (FEFO Alerts)
        $alertDays = (int) (StoreSetting::query()->value('expiry_alert_days') ?? 30);
        $expiringBatches = ProductBatch::query()
            ->with('product:id,name_ar,name_en,sku')
            ->expiringSoon($alertDays)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->get()
            ->map(fn (ProductBatch $b): array => [
                'batch_id' => $b->id,
                'batch_number' => $b->batch_number,
                'product_id' => $b->product_id,
                'product_name' => $b->product?->localized_name,
                'remaining_quantity' => (float) $b->remaining_quantity,
                'expiry_date' => $b->expiry_date?->toDateString(),
                'days_remaining' => $b->expiry_date ? (int) now()->startOfDay()->diffInDays($b->expiry_date, false) : null,
                'is_expired' => $b->isExpired(),
            ])
            ->values();

        return [
            'low_stock' => $lowStock,
            'out_of_stock' => $outOfStock,
            'expiring_batches' => $expiringBatches,
            'counts' => [
                'low_stock' => count($lowStock),
                'out_of_stock' => count($outOfStock),
                'expiring_batches' => $expiringBatches->count(),
            ],
        ];
    }

    /**
     * جلب جميع الدفعات التي دخلت فترة التنبيه المحددة في alert_before_days لكل دفعة (الافتراضي 60 يوماً)
     * يغذّي المسار GET /api/inventory/expiring-soon ونظام الإشعارات الصوتية في Flutter.
     *
     * @param int|null $branchId معرّف الفرع اختيارياً
     * @return array<int, array<string, mixed>>
     */
    public function getExpiringSoonBatches(?int $branchId = null): array
    {
        $batches = ProductBatch::query()
            ->with('product:id,name_ar,name_en,sku,barcode')
            ->where('is_active', true)
            ->where('remaining_quantity', '>', 0)
            ->whereNotNull('expiry_date')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('expiry_date', 'asc')
            ->get();

        $today = now()->startOfDay();
        $alertList = [];

        foreach ($batches as $batch) {
            $thresholdDays = (int) ($batch->alert_before_days ?: 60);
            $daysRemaining = (int) $today->diffInDays($batch->expiry_date->copy()->startOfDay(), false);

            if ($daysRemaining <= $thresholdDays) {
                $alertList[] = [
                    'batch_id' => $batch->id,
                    'batch_number' => $batch->batch_number,
                    'product_id' => $batch->product_id,
                    'product_name_ar' => $batch->product?->name_ar,
                    'product_name_en' => $batch->product?->name_en,
                    'product_name' => $batch->product?->localized_name,
                    'sku' => $batch->product?->sku,
                    'barcode' => $batch->product?->barcode,
                    'remaining_quantity' => (float) $batch->remaining_quantity,
                    'manufacture_date' => $batch->manufacture_date?->toDateString(),
                    'expiry_date' => $batch->expiry_date->toDateString(),
                    'alert_before_days' => $thresholdDays,
                    'days_remaining' => $daysRemaining,
                    'is_expired' => $daysRemaining < 0,
                ];
            }
        }

        return $alertList;
    }
}
