<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\AdjustStockRequest;
use App\Http\Resources\ProductBatchResource;
use App\Http\Resources\StockMovementResource;
use App\Models\ProductBatch;
use App\Models\StockMovement;
use App\Services\InventoryService;
use App\Support\StoreContext;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم المخزون وحركاته وتنبيهاته (InventoryController - شاشة 5 وشاشة 14)
 * يعرض ملخص قيمة المخزون، أحدث حركات المخزون مع stock_before و stock_after،
 * تعديل المخزون اليدوي، وتنبيهات النقص والنفاد والصلاحية (FEFO).
 */
class InventoryController extends Controller
{
    use ApiResponse;

    /**
     * حقن خدمة المخزون
     */
    public function __construct(
        protected InventoryService $inventoryService
    ) {}

    /**
     * ملخص شاشة المخزون (شاشة 5) شاملاً القيمة والأعداد وآخر 10 حركات مخزنية
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function summary(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : StoreContext::getBranchId();

        $summary = $this->inventoryService->getInventorySummary($branchId);

        $recentMovements = StockMovement::query()
            ->with(['product:id,name_ar,name_en,sku', 'user:id,name', 'productBatch'])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->latest('id')
            ->limit(10)
            ->get();

        return $this->successResponse([
            'summary' => $summary,
            'recent_movements' => StockMovementResource::collection($recentMovements),
        ]);
    }

    /**
     * قائمة حركات المخزون مع الفلترة بالمنتج والنوع والتاريخ
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function movements(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : StoreContext::getBranchId();

        $paginator = StockMovement::query()
            ->with(['product:id,name_ar,name_en,sku', 'user:id,name', 'productBatch'])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', (int) $request->query('product_id')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', (string) $request->query('type')))
            ->latest('id')
            ->paginate(min(100, max(10, (int) $request->query('per_page', 20))));

        return $this->paginatedResponse(StockMovementResource::collection($paginator), $paginator);
    }

    /**
     * تنفيذ تعديل جردي يدوي للمخزون (زيادة / نقصان / تالف)
     *
     * @param AdjustStockRequest $request
     * @return JsonResponse
     */
    public function adjust(AdjustStockRequest $request): JsonResponse
    {
        $movement = $this->inventoryService->adjustStock($request->validated(), $request->user());
        $movement->load(['product:id,name_ar,name_en,sku', 'user:id,name', 'productBatch']);

        return $this->createdResponse(new StockMovementResource($movement));
    }

    /**
     * تنبيهات المخزون والصلاحية (شاشة 14): منخفضة المخزون، نافدة، وقريبة انتهاء الصلاحية
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function alerts(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : StoreContext::getBranchId();

        return $this->successResponse($this->inventoryService->getStockAlerts($branchId));
    }

    /**
     * الدفعات القريبة من انتهاء الصلاحية بناءً على حقل alert_before_days لكل دفعة (GET /api/inventory/expiring-soon)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function expiringSoon(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : StoreContext::getBranchId();

        $items = $this->inventoryService->getExpiringSoonBatches($branchId);

        return $this->successResponse([
            'count' => count($items),
            'batches' => $items,
        ]);
    }

    /**
     * عرض دفعات الصلاحية (FEFO) لمنتج محدد أو للفرع بالكامل
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function batches(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : StoreContext::getBranchId();

        $batches = ProductBatch::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', (int) $request->query('product_id')))
            ->where('remaining_quantity', '>', 0)
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('expiry_date', 'asc')
            ->get();

        return $this->successResponse(ProductBatchResource::collection($batches));
    }
}
