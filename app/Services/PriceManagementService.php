<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * خدمة التعديل السريع والجماعي للأسعار (PriceManagementService)
 * مخصصة للمالك والمدير فقط وتدعم:
 * 1. التعديل السريع لصنف واحد (PATCH /api/products/{id}/quick-price) مع تحديث updated_at لالتقاطه في Delta Sync.
 * 2. التحديث الجماعي بنسبة مئوية (+/-) مع خيار التقريب التلقائي (0, 100, 500, 1000).
 * 3. المعاينة الآمنة قبل التنفيذ (preview: true) لأول 50 منتجاً دون تعديل قاعدة البيانات.
 * 4. التنفيذ الآمن للكميات الكبيرة باستخدام chunkById(100) داخل DB::transaction لحماية الرام وتسجيل سجل الأسعار.
 */
class PriceManagementService
{
    /**
     * حساب السعر الجديد بعد تطبيق النسبة المئوية والتقريب التلقائي لمنع الكسور غير العملية
     *
     * @param float $oldPrice السعر القديم
     * @param float $percentage النسبة المئوية (مثلاً 10 لزيادة 10% أو -5 لخصم 5%)
     * @param int $roundingStep خطوة التقريب (0 بدون تقريب، 100، 500، 1000)
     * @return float
     */
    public function calculateAdjustedPrice(float $oldPrice, float $percentage, int $roundingStep = 0): float
    {
        $rawNew = max(0.0, $oldPrice * (1.0 + ($percentage / 100.0)));

        if ($roundingStep > 0) {
            return round($rawNew / $roundingStep) * $roundingStep;
        }

        return round($rawNew, 2);
    }

    /**
     * التعديل السريع لسعر بيع صنف واحد مع تحديث الوحدة الأساسية وسجل تغير الأسعار و updated_at للـ Delta Sync
     *
     * @param Product $product المنتج المستهدف
     * @param float $newSellPrice سعر البيع الجديد
     * @param string|null $reason سبب التعديل (اختياري)
     * @param User $user المالك أو المدير المنفذ
     * @return Product
     */
    public function quickUpdatePrice(Product $product, float $newSellPrice, ?string $reason, User $user): Product
    {
        return DB::transaction(function () use ($product, $newSellPrice, $reason, $user): Product {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $oldSell = round((float) $locked->sale_price, 2);
            $oldCost = round((float) $locked->cost_price, 2);
            $resolvedNewSell = round(max(0.0, $newSellPrice), 2);
            $now = now();

            $locked->sale_price = $resolvedNewSell;
            $locked->updated_at = $now;
            $locked->save();

            // مزامنة سعر الوحدة الأساسية وتحديث updated_at لالتقاطها تلقائياً في Delta Sync لأجهزة الكاشير
            $locked->units()->where('is_base_unit', true)->update([
                'sale_price' => $resolvedNewSell,
                'updated_at' => $now,
            ]);

            if ($oldSell !== $resolvedNewSell) {
                ProductPriceHistory::query()->create([
                    'store_id' => $locked->store_id,
                    'product_id' => $locked->id,
                    'user_id' => $user->id,
                    'old_cost_price' => $oldCost,
                    'new_cost_price' => $oldCost,
                    'old_sell_price' => $oldSell,
                    'new_sell_price' => $resolvedNewSell,
                    'reason' => ($reason !== null && trim($reason) !== '') ? trim($reason) : 'تعديل سعر سريع',
                    'created_at' => $now,
                ]);
            }

            AuditLog::record(
                action: 'product_quick_price_updated',
                auditable: $locked,
                oldValues: ['sale_price' => $oldSell],
                newValues: ['sale_price' => $resolvedNewSell, 'reason' => $reason],
                storeId: $user->store_id,
                branchId: $user->branch_id,
                userId: $user->id
            );

            // إعادة تقييم هامش الربح في محرك الذكاء المالي (لتحديث أو إغلاق التنبيه الحرج فور تعديل السعر)
            app(FinancialIntelligenceService::class)->evaluateMarginCompressionForProduct($locked, $user->branch_id);

            return $locked->load(['category', 'units', 'batches']);
        });
    }

    /**
     * التحديث الجماعي للأسعار بنسبة مئوية (+/-) مع خيار المعاينة (preview: true) أو التنفيذ بـ chunkById(100)
     *
     * @param array<string, mixed> $data (scope, category_id, percentage, rounding_step, reason, preview)
     * @param User $user المالك أو المدير المنفذ
     * @return array<string, mixed>
     */
    public function bulkUpdatePrices(array $data, User $user): array
    {
        $scope = (string) ($data['scope'] ?? 'all');
        $categoryId = isset($data['category_id']) ? (int) $data['category_id'] : null;
        $percentage = (float) $data['percentage'];
        $roundingStep = (int) ($data['rounding_step'] ?? 0);
        $reason = trim((string) ($data['reason'] ?? 'تحديث جماعي للأسعار'));
        $isPreview = filter_var($data['preview'] ?? true, FILTER_VALIDATE_BOOL);

        $baseQuery = Product::query()
            ->where('is_active', true)
            ->when($scope === 'category' && $categoryId !== null, fn ($q) => $q->where('category_id', $categoryId));

        $totalMatching = (clone $baseQuery)->count();

        // وضع المعاينة الآمن (preview: true): إرجاع أول 50 منتجاً بالسعر القديم والجديد المقترح بدون تعديل القاعدة
        if ($isPreview) {
            $previewRows = (clone $baseQuery)
                ->select(['id', 'name_ar', 'name_en', 'sku', 'barcode', 'sale_price', 'cost_price'])
                ->orderBy('id')
                ->limit(50)
                ->get()
                ->map(function (Product $p) use ($percentage, $roundingStep): array {
                    $oldSell = round((float) $p->sale_price, 2);
                    $newSell = $this->calculateAdjustedPrice($oldSell, $percentage, $roundingStep);
                    return [
                        'id' => $p->id,
                        'name_ar' => $p->name_ar,
                        'name_en' => $p->name_en,
                        'sku' => $p->sku,
                        'old_sell_price' => $oldSell,
                        'new_sell_price' => $newSell,
                        'difference' => round($newSell - $oldSell, 2),
                    ];
                })
                ->values();

            return [
                'preview' => true,
                'scope' => $scope,
                'category_id' => $categoryId,
                'percentage' => $percentage,
                'rounding_step' => $roundingStep,
                'total_matching' => $totalMatching,
                'preview_count' => $previewRows->count(),
                'items' => $previewRows,
            ];
        }

        // وضع التنفيذ الفعلي (preview: false): داخل DB::transaction باستخدام chunkById(100) لحماية الرام
        $updatedCount = 0;
        $now = now();

        DB::transaction(function () use (
            $baseQuery,
            $percentage,
            $roundingStep,
            $reason,
            $user,
            $now,
            &$updatedCount
        ): void {
            (clone $baseQuery)
                ->select(['id', 'store_id', 'cost_price', 'sale_price'])
                ->chunkById(100, function ($products) use (
                    $percentage,
                    $roundingStep,
                    $reason,
                    $user,
                    $now,
                    &$updatedCount
                ): void {
                    $historyBatch = [];

                    foreach ($products as $product) {
                        $oldSell = round((float) $product->sale_price, 2);
                        $oldCost = round((float) $product->cost_price, 2);
                        $newSell = $this->calculateAdjustedPrice($oldSell, $percentage, $roundingStep);

                        if ($newSell === $oldSell) {
                            continue;
                        }

                        // تحديث السعر و updated_at لضمان سحب الأسعار الجديدة عبر Delta Sync في أجهزة الكاشير
                        DB::table('products')
                            ->where('id', $product->id)
                            ->update([
                                'sale_price' => $newSell,
                                'updated_at' => $now,
                            ]);

                        DB::table('product_units')
                            ->where('product_id', $product->id)
                            ->where('is_base_unit', true)
                            ->update([
                                'sale_price' => $newSell,
                                'updated_at' => $now,
                            ]);

                        $historyBatch[] = [
                            'store_id' => $product->store_id,
                            'product_id' => $product->id,
                            'user_id' => $user->id,
                            'old_cost_price' => $oldCost,
                            'new_cost_price' => $oldCost,
                            'old_sell_price' => $oldSell,
                            'new_sell_price' => $newSell,
                            'reason' => $reason,
                            'created_at' => $now,
                        ];

                        $updatedCount++;
                    }

                    if (!empty($historyBatch)) {
                        ProductPriceHistory::query()->insert($historyBatch);
                    }
                });

            AuditLog::record(
                action: 'products_bulk_price_updated',
                auditable: null,
                newValues: [
                    'percentage' => $percentage,
                    'rounding_step' => $roundingStep,
                    'updated_count' => $updatedCount,
                    'reason' => $reason,
                ],
                storeId: $user->store_id,
                branchId: $user->branch_id,
                userId: $user->id
            );
        });

        return [
            'preview' => false,
            'scope' => $scope,
            'category_id' => $categoryId,
            'percentage' => $percentage,
            'rounding_step' => $roundingStep,
            'reason' => $reason,
            'total_matching' => $totalMatching,
            'updated_count' => $updatedCount,
            'server_time' => $now->utc()->toIso8601String(),
        ];
    }
}
