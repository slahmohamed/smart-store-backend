<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockMovement;
use App\Models\Stocktake;
use App\Models\StocktakeItem;
use App\Models\User;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * خدمة جرد المخزون والتدقيق المخزني (StocktakeService)
 * تتولى إدارة دورة الجرد بالكامل للمالك والمدير:
 * 1. فتح جلسة جرد جديدة (شاملة أو لقسم محدد category_id).
 * 2. تسجيل وتحديث الجرد الفعلي للأصناف مع الحساب التلقائي للفرق والأثر المالي بالتكلفة.
 * 3. اعتماد الجرد داخل DB::transaction مع lockForUpdate() لتسوية المخزون وتسجيل حركات stock_movements.
 * 4. استعراض أرشيف تقارير الجرد السابقة بترقيم paginate(20).
 */
class StocktakeService
{
    /**
     * حقن خدمة المخزون لتنفيذ حركات التسوية الفعلية وحفظ stock_movements عند الاعتماد
     */
    public function __construct(
        protected InventoryService $inventoryService
    ) {}

    /**
     * بدء جلسة جرد مخزون جديدة (شاملة إذا كان category_id = null أو لقسم محدد)
     *
     * @param array<string, mixed> $data بيانات الجلسة (category_id, branch_id, notes)
     * @param User $user المالك أو المدير الذي بدأ الجرد
     * @return Stocktake
     */
    public function startStocktake(array $data, User $user): Stocktake
    {
        $stocktake = Stocktake::query()->create([
            'store_id' => $user->store_id,
            'branch_id' => (int) ($data['branch_id'] ?? $user->branch_id),
            'user_id' => $user->id,
            'category_id' => $data['category_id'] ?? null,
            'status' => Stocktake::STATUS_DRAFT,
            'total_shortage_value' => 0,
            'total_surplus_value' => 0,
            'notes' => $data['notes'] ?? null,
        ]);

        return $stocktake->load(['user:id,name', 'category:id,name_ar,name_en', 'items']);
    }

    /**
     * إضافة أو تحديث الجرد الفعلي لصنف واحد داخل جلسة جرد مفتوحة (draft)
     * يحسب تلقائياً:
     * - difference = actual_quantity - system_quantity
     * - financial_impact = difference * unit_cost
     * ويعيد حساب إجمالي العجز والفائض المالي في الجلسة.
     *
     * @param Stocktake $stocktake جلسة الجرد
     * @param array<string, mixed> $data (product_id, actual_quantity, reason)
     * @param User $user المستخدم المنفذ
     * @return StocktakeItem
     */
    public function upsertItem(Stocktake $stocktake, array $data, User $user): StocktakeItem
    {
        if ($stocktake->status !== Stocktake::STATUS_DRAFT) {
            throw new DomainException(
                app()->getLocale() === 'en'
                    ? 'Cannot modify items of an already completed stocktake.'
                    : 'لا يمكن تعديل أصناف جلسة جرد تم اعتمادها مسبقاً.'
            );
        }

        return DB::transaction(function () use ($stocktake, $data, $user): StocktakeItem {
            $product = Product::query()->findOrFail((int) $data['product_id']);
            $branchId = (int) ($stocktake->branch_id ?? $user->branch_id);

            // قراءة الكمية المسجلة حالياً في النظام من دفعات الفرع النشطة
            $systemQuantity = round(
                (float) ProductBatch::query()
                    ->where('branch_id', $branchId)
                    ->where('product_id', $product->id)
                    ->where('is_active', true)
                    ->sum('remaining_quantity'),
                3
            );

            $actualQuantity = round((float) $data['actual_quantity'], 3);
            $difference = round($actualQuantity - $systemQuantity, 3);
            $unitCost = round((float) $product->cost_price, 2);
            $financialImpact = round($difference * $unitCost, 2);

            // تحديد السبب تلقائياً عند الفائض أو قبول السبب المختار عند العجز
            $reason = $data['reason'] ?? null;
            if ($difference > 0 && empty($reason)) {
                $reason = StocktakeItem::REASON_SURPLUS;
            } elseif ($difference < 0 && empty($reason)) {
                $reason = StocktakeItem::REASON_UNEXPLAINED;
            } elseif ($difference == 0.0) {
                $reason = null;
            }

            $item = StocktakeItem::query()->updateOrCreate(
                [
                    'stocktake_id' => $stocktake->id,
                    'product_id' => $product->id,
                ],
                [
                    'store_id' => $stocktake->store_id,
                    'system_quantity' => $systemQuantity,
                    'actual_quantity' => $actualQuantity,
                    'difference' => $difference,
                    'unit_cost' => $unitCost,
                    'financial_impact' => $financialImpact,
                    'reason' => $reason,
                ]
            );

            $this->recalculateTotals($stocktake);

            return $item->load('product:id,name_ar,name_en,sku,barcode,cost_price,sale_price');
        });
    }

    /**
     * اعتماد جلسة الجرد داخل DB::transaction مع lockForUpdate():
     * - يحدّث كمية كل منتج في المخزون لتطابق actual_quantity
     * - يسجّل حركة تسوية في stock_movements لكل صنف فيه فرق
     * - يغيّر حالة الجرد إلى completed ويحفظ إجمالي العجز والفائض المالي في الأرشيف
     *
     * @param Stocktake $stocktake جلسة الجرد المراد اعتمادها
     * @param User $user المالك أو المدير المعتمد للجرد
     * @return Stocktake
     */
    public function approveStocktake(Stocktake $stocktake, User $user): Stocktake
    {
        return DB::transaction(function () use ($stocktake, $user): Stocktake {
            $lockedStocktake = Stocktake::query()
                ->whereKey($stocktake->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedStocktake->status === Stocktake::STATUS_COMPLETED) {
                throw new DomainException(
                    app()->getLocale() === 'en'
                        ? 'This stocktake has already been approved.'
                        : 'تم اعتماد جلسة الجرد هذه مسبقاً.'
                );
            }

            $items = StocktakeItem::query()
                ->with('product')
                ->where('stocktake_id', $lockedStocktake->id)
                ->get();

            if ($items->isEmpty()) {
                throw new DomainException(
                    app()->getLocale() === 'en'
                        ? 'Please count at least one product before approving the stocktake.'
                        : 'يرجى جرد صنف واحد على الأقل قبل اعتماد الجرد.'
                );
            }

            $branchId = (int) ($lockedStocktake->branch_id ?? $user->branch_id);
            $totalShortage = 0.0;
            $totalSurplus = 0.0;

            foreach ($items as $item) {
                $product = Product::query()
                    ->whereKey($item->product_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // قراءة أحدث رصيد لحظي داخل القفل (lockForUpdate) لضمان التطابق التام مع actual_quantity
                $currentSystemQty = round(
                    (float) ProductBatch::query()
                        ->where('branch_id', $branchId)
                        ->where('product_id', $product->id)
                        ->where('is_active', true)
                        ->lockForUpdate()
                        ->sum('remaining_quantity'),
                    3
                );

                $actualQty = round((float) $item->actual_quantity, 3);
                $diff = round($actualQty - $currentSystemQty, 3);
                $unitCost = round((float) $product->cost_price, 2);
                $impact = round($diff * $unitCost, 2);

                $item->update([
                    'system_quantity' => $currentSystemQty,
                    'difference' => $diff,
                    'unit_cost' => $unitCost,
                    'financial_impact' => $impact,
                ]);

                if ($diff < 0) {
                    $totalShortage += abs($impact);
                } elseif ($diff > 0) {
                    $totalSurplus += $impact;
                }

                // تسجيل حركة تسوية فعلية في stock_movements وتحديث الدفعات لكل صنف فيه فرق
                if ($diff != 0.0) {
                    $movementType = $diff > 0
                        ? StockMovement::TYPE_ADJUSTMENT_IN
                        : ($item->reason === StocktakeItem::REASON_DAMAGED || $item->reason === StocktakeItem::REASON_EXPIRED
                            ? StockMovement::TYPE_DAMAGE
                            : StockMovement::TYPE_ADJUSTMENT_OUT);

                    $this->inventoryService->adjustStock([
                        'branch_id' => $branchId,
                        'product_id' => $product->id,
                        'type' => $movementType,
                        'quantity' => abs($diff),
                        'cost_price' => $unitCost,
                        'notes' => sprintf(
                            'تسوية جرد مخزون #%d (%s)',
                            $lockedStocktake->id,
                            $item->reason ?? ($diff > 0 ? 'surplus' : 'unexplained')
                        ),
                    ], $user);
                }
            }

            $lockedStocktake->update([
                'status' => Stocktake::STATUS_COMPLETED,
                'total_shortage_value' => round($totalShortage, 2),
                'total_surplus_value' => round($totalSurplus, 2),
                'completed_at' => now(),
            ]);

            AuditLog::record(
                action: 'stocktake_approved',
                auditable: $lockedStocktake,
                newValues: [
                    'stocktake_id' => $lockedStocktake->id,
                    'items_count' => $items->count(),
                    'total_shortage_value' => round($totalShortage, 2),
                    'total_surplus_value' => round($totalSurplus, 2),
                ],
                storeId: $user->store_id,
                branchId: $branchId,
                userId: $user->id
            );

            return $lockedStocktake->load([
                'user:id,name',
                'category:id,name_ar,name_en',
                'items.product:id,name_ar,name_en,sku,barcode',
            ]);
        });
    }

    /**
     * استعراض أرشيف تقارير الجرد السابقة مرتبة من الأحدث للأقدم مع الترقيم (paginate 20)
     *
     * @param int $perPage عدد التقارير في الصفحة (الافتراضي 20)
     * @return LengthAwarePaginator
     */
    public function listStocktakes(int $perPage = 20): LengthAwarePaginator
    {
        return Stocktake::query()
            ->with([
                'user:id,name',
                'category:id,name_ar,name_en',
                'items.product:id,name_ar,name_en,sku,barcode',
            ])
            ->withCount('items')
            ->latest('id')
            ->paginate(min(50, max(1, $perPage)));
    }

    /**
     * إعادة حساب إجمالي قيمة العجز وإجمالي قيمة الفائض بالتكلفة لجلسة جرد
     *
     * @param Stocktake $stocktake
     */
    private function recalculateTotals(Stocktake $stocktake): void
    {
        $items = StocktakeItem::query()
            ->where('stocktake_id', $stocktake->id)
            ->get(['difference', 'financial_impact']);

        $shortage = 0.0;
        $surplus = 0.0;

        foreach ($items as $it) {
            $impact = (float) $it->financial_impact;
            if ((float) $it->difference < 0) {
                $shortage += abs($impact);
            } elseif ((float) $it->difference > 0) {
                $surplus += $impact;
            }
        }

        $stocktake->update([
            'total_shortage_value' => round($shortage, 2),
            'total_surplus_value' => round($surplus, 2),
        ]);
    }
}
