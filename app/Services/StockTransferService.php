<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * خدمة التحويل المخزني بين الفروع (StockTransferService)
 * تدير نقل البضاعة بأمان تام بين فرعين داخل نفس المتجر:
 * 1. عند الإرسال (createTransfer): تقفل مخزون الفرع المُرسل (lockForUpdate) داخل DB::transaction وتخصم الكميات بنظام FEFO.
 * 2. عند الاستلام (receiveTransfer): تقفل سجل التحويل وتضيف الكميات إلى الفرع المستلم مع تحديث branch_products وحركات المخزون.
 * 3. عند الإلغاء (cancelTransfer): تُعيد الكميات المخصومة تلقائياً إلى الفرع المُرسل إذا كان التحويل ما زال pending.
 */
class StockTransferService
{
    /**
     * حقن خدمة المخزون لإدارة الخصم FEFO والإضافة ومزامنة branch_products
     */
    public function __construct(
        protected InventoryService $inventoryService
    ) {}

    /**
     * إنشاء وإرسال أمر تحويل مخزني جديد (يخصم الكمية فوراً من الفرع المُرسل داخل معاملة مقفلة)
     *
     * @param array<string, mixed> $data بيانات التحويل (from_branch_id, to_branch_id, notes, items[])
     * @param User $user المستخدم المنفذ (مالك أو مدير)
     * @return StockTransfer
     */
    public function createTransfer(array $data, User $user): StockTransfer
    {
        $storeId = (int) $user->store_id;
        $fromBranchId = (int) $data['from_branch_id'];
        $toBranchId = (int) $data['to_branch_id'];

        if ($fromBranchId === $toBranchId) {
            throw new DomainException(
                app()->getLocale() === 'en'
                    ? 'Source and destination branches must be different.'
                    : 'يجب اختيار فرعين مختلفين للتحويل المخزني.'
            );
        }

        // التحقق من تبعية الفرعين لنفس المتجر وأنهما نشطان
        $fromBranch = Branch::query()->where('id', $fromBranchId)->where('is_active', true)->first();
        $toBranch = Branch::query()->where('id', $toBranchId)->where('is_active', true)->first();

        if ($fromBranch === null || $toBranch === null) {
            throw new DomainException(
                app()->getLocale() === 'en'
                    ? 'One or both selected branches are invalid or inactive.'
                    : 'أحد الفرعين المحددين غير صالح أو غير نشط.'
            );
        }

        return DB::transaction(function () use ($data, $user, $storeId, $fromBranch, $toBranch): StockTransfer {
            $transfer = StockTransfer::query()->create([
                'store_id' => $storeId,
                'from_branch_id' => $fromBranch->id,
                'to_branch_id' => $toBranch->id,
                'created_by' => $user->id,
                'status' => StockTransfer::STATUS_PENDING,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
            ]);

            foreach ($data['items'] as $itemInput) {
                $product = Product::query()->findOrFail((int) $itemInput['product_id']);
                $qty = round((float) $itemInput['quantity'], 3);
                if ($qty <= 0) {
                    continue;
                }

                // خصم الكمية فوراً من الفرع المُرسل داخل lockForUpdate() مع منع البيع/التحويل بالسالب
                $allocations = $this->inventoryService->deductFefo(
                    branchId: $fromBranch->id,
                    product: $product,
                    baseQuantity: $qty,
                    movementType: StockMovement::TYPE_TRANSFER_OUT,
                    referenceType: StockTransfer::class,
                    referenceId: $transfer->id,
                    userId: $user->id,
                    notes: "تحويل صادر إلى فرع {$toBranch->name_ar} (#{$transfer->id})"
                );

                // حساب متوسط التكلفة المرجح للكمية المحوّلة للحفاظ على دقة التكلفة عند الاستلام
                $totalAllocatedCost = 0.0;
                $totalAllocatedQty = 0.0;
                foreach ($allocations as $alloc) {
                    $totalAllocatedCost += ((float) $alloc['quantity']) * ((float) $alloc['cost_price']);
                    $totalAllocatedQty += (float) $alloc['quantity'];
                }
                $weightedCost = $totalAllocatedQty > 0
                    ? round($totalAllocatedCost / $totalAllocatedQty, 2)
                    : (float) $product->cost_price;

                StockTransferItem::query()->create([
                    'store_id' => $storeId,
                    'transfer_id' => $transfer->id,
                    'product_id' => $product->id,
                    'quantity' => $qty,
                    'unit_cost' => $weightedCost,
                ]);
            }

            AuditLog::record(
                action: 'stock_transfer_created',
                auditable: $transfer,
                newValues: [
                    'from_branch_id' => $fromBranch->id,
                    'to_branch_id' => $toBranch->id,
                    'items_count' => count($data['items']),
                ],
                storeId: $storeId,
                branchId: $fromBranch->id,
                userId: $user->id
            );

            return $transfer->load(['fromBranch', 'toBranch', 'creator:id,name', 'receiver:id,name', 'items.product:id,name_ar,name_en,sku,barcode,base_unit_ar,base_unit_en']);
        });
    }

    /**
     * تأكيد استلام أمر التحويل في الفرع المستلم وإضافة الكميات إلى مخزونه داخل DB::transaction مقفلة
     *
     * @param StockTransfer $transfer سجل التحويل
     * @param User $user المستخدم المستلم
     * @return StockTransfer
     */
    public function receiveTransfer(StockTransfer $transfer, User $user): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $user): StockTransfer {
            $locked = StockTransfer::query()
                ->with(['fromBranch', 'toBranch', 'items.product'])
                ->whereKey($transfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== StockTransfer::STATUS_PENDING) {
                throw new DomainException(
                    app()->getLocale() === 'en'
                        ? 'This stock transfer has already been processed.'
                        : 'تمت معالجة أمر التحويل هذا مسبقاً ولا يمكن استلامه مرة أخرى.'
                );
            }

            foreach ($locked->items as $item) {
                if ($item->product === null) {
                    continue;
                }

                // إضافة الكمية المستلمة إلى دفعات ومخزون الفرع المستلم وتحديث branch_products
                $this->inventoryService->addStock(
                    branchId: (int) $locked->to_branch_id,
                    product: $item->product,
                    baseQuantity: (float) $item->quantity,
                    costPrice: (float) $item->unit_cost > 0 ? (float) $item->unit_cost : (float) $item->product->cost_price,
                    replacementPrice: $item->product->replacement_price !== null ? (float) $item->product->replacement_price : null,
                    movementType: StockMovement::TYPE_TRANSFER_IN,
                    referenceType: StockTransfer::class,
                    referenceId: $locked->id,
                    userId: $user->id,
                    notes: "استلام تحويل وارد من فرع {$locked->fromBranch?->name_ar} (#{$locked->id})"
                );
            }

            $locked->update([
                'status' => StockTransfer::STATUS_RECEIVED,
                'received_by' => $user->id,
                'received_at' => now(),
            ]);

            AuditLog::record(
                action: 'stock_transfer_received',
                auditable: $locked,
                newValues: [
                    'status' => StockTransfer::STATUS_RECEIVED,
                    'received_by' => $user->id,
                    'to_branch_id' => $locked->to_branch_id,
                ],
                storeId: (int) $locked->store_id,
                branchId: (int) $locked->to_branch_id,
                userId: $user->id
            );

            return $locked->fresh(['fromBranch', 'toBranch', 'creator:id,name', 'receiver:id,name', 'items.product:id,name_ar,name_en,sku,barcode,base_unit_ar,base_unit_en']);
        });
    }

    /**
     * إلغاء أمر تحويل معلّق وإعادة الكميات المخصومة تلقائياً إلى الفرع المُرسل
     *
     * @param StockTransfer $transfer سجل التحويل
     * @param User $user المستخدم الملغي
     * @return StockTransfer
     */
    public function cancelTransfer(StockTransfer $transfer, User $user): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $user): StockTransfer {
            $locked = StockTransfer::query()
                ->with(['fromBranch', 'toBranch', 'items.product'])
                ->whereKey($transfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== StockTransfer::STATUS_PENDING) {
                throw new DomainException(
                    app()->getLocale() === 'en'
                        ? 'Only pending transfers can be cancelled.'
                        : 'يمكن إلغاء التحويلات المعلّقة فقط.'
                );
            }

            foreach ($locked->items as $item) {
                if ($item->product === null) {
                    continue;
                }

                $this->inventoryService->addStock(
                    branchId: (int) $locked->from_branch_id,
                    product: $item->product,
                    baseQuantity: (float) $item->quantity,
                    costPrice: (float) $item->unit_cost > 0 ? (float) $item->unit_cost : (float) $item->product->cost_price,
                    replacementPrice: $item->product->replacement_price !== null ? (float) $item->product->replacement_price : null,
                    movementType: StockMovement::TYPE_ADJUSTMENT_IN,
                    referenceType: StockTransfer::class,
                    referenceId: $locked->id,
                    userId: $user->id,
                    notes: "إلغاء تحويل مخزني وإرجاع الكمية للفرع (#{$locked->id})"
                );
            }

            $locked->update([
                'status' => StockTransfer::STATUS_CANCELLED,
            ]);

            AuditLog::record(
                action: 'stock_transfer_cancelled',
                auditable: $locked,
                newValues: ['status' => StockTransfer::STATUS_CANCELLED],
                storeId: (int) $locked->store_id,
                branchId: (int) $locked->from_branch_id,
                userId: $user->id
            );

            return $locked->fresh(['fromBranch', 'toBranch', 'creator:id,name', 'receiver:id,name', 'items.product:id,name_ar,name_en,sku,barcode,base_unit_ar,base_unit_en']);
        });
    }
}
