<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Stocktake;
use App\Models\StocktakeItem;
use App\Services\StocktakeService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * متحكم جرد المخزون والتدقيق المخزني (StocktakeController)
 * متاح حصرياً للمالك (owner) والمدير (manager)؛ أي محاولة وصول من الكاشير تُرفض بـ 403 Forbidden.
 */
class StocktakeController extends Controller
{
    use ApiResponse;

    /**
     * حقن خدمة جرد المخزون
     */
    public function __construct(
        protected StocktakeService $stocktakeService
    ) {}

    /**
     * التحقق الصارم من أن المستخدم مالك أو مدير فقط
     */
    private function isOwnerOrManager(Request $request): bool
    {
        return $request->user()?->hasAnyRole(['owner', 'manager']) ?? false;
    }

    /**
     * عرض أرشيف تقارير الجرد السابقة بترقيم paginate(20) (GET /api/stocktakes)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        if (!$this->isOwnerOrManager($request)) {
            return $this->errorResponse('ليس لديك الصلاحية الكافية للوصول إلى جرد المخزون.', 403);
        }

        $paginator = $this->stocktakeService->listStocktakes(
            perPage: (int) $request->query('per_page', 20)
        );

        $rows = collect($paginator->items())->map(fn (Stocktake $st): array => $this->formatStocktake($st))->values();

        return response()->json([
            'success' => true,
            'message' => app()->getLocale() === 'en' ? 'Stocktakes retrieved successfully.' : 'تم جلب أرشيف الجرد بنجاح.',
            'data' => $rows,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * عرض تفاصيل جلسة جرد واحدة (GET /api/stocktakes/{stocktake})
     *
     * @param Request $request
     * @param Stocktake $stocktake
     * @return JsonResponse
     */
    public function show(Request $request, Stocktake $stocktake): JsonResponse
    {
        if (!$this->isOwnerOrManager($request)) {
            return $this->errorResponse('ليس لديك الصلاحية الكافية للوصول إلى جرد المخزون.', 403);
        }

        $stocktake->load(['user:id,name', 'category:id,name_ar,name_en', 'items.product:id,name_ar,name_en,sku,barcode']);

        return $this->successResponse($this->formatStocktake($stocktake));
    }

    /**
     * بدء جلسة جرد جديدة (كامل للمتجر أو لقسم محدد category_id) (POST /api/stocktakes)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        if (!$this->isOwnerOrManager($request)) {
            return $this->errorResponse('بدء جلسة جرد المخزون متاح للمالك والمدير فقط.', 403);
        }

        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $stocktake = $this->stocktakeService->startStocktake($validated, $request->user());

        return $this->createdResponse(
            $this->formatStocktake($stocktake),
            app()->getLocale() === 'en' ? 'Stocktake session started.' : 'تم بدء جلسة جرد المخزون بنجاح.'
        );
    }

    /**
     * إضافة أو تحديث الجرد الفعلي لصنف محدد داخل الجلسة (POST /api/stocktakes/{stocktake}/items)
     *
     * @param Request $request
     * @param Stocktake $stocktake
     * @return JsonResponse
     */
    public function upsertItem(Request $request, Stocktake $stocktake): JsonResponse
    {
        if (!$this->isOwnerOrManager($request)) {
            return $this->errorResponse('تحديث بنود الجرد متاح للمالك والمدير فقط.', 403);
        }

        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'actual_quantity' => ['required', 'numeric', 'min:0'],
            'reason' => [
                'nullable',
                'string',
                Rule::in([
                    StocktakeItem::REASON_DAMAGED,
                    StocktakeItem::REASON_EXPIRED,
                    StocktakeItem::REASON_SALE_ERROR,
                    StocktakeItem::REASON_UNEXPLAINED,
                    StocktakeItem::REASON_SURPLUS,
                ]),
            ],
        ]);

        $item = $this->stocktakeService->upsertItem($stocktake, $validated, $request->user());
        $stocktake->refresh();

        return $this->successResponse([
            'item' => $this->formatItem($item),
            'stocktake_totals' => [
                'total_shortage_value' => (float) $stocktake->total_shortage_value,
                'total_surplus_value' => (float) $stocktake->total_surplus_value,
            ],
        ], app()->getLocale() === 'en' ? 'Item count recorded.' : 'تم حفظ جرد الصنف بنجاح.');
    }

    /**
     * اعتماد جلسة الجرد وتسوية المخزون وتسجيل حركات stock_movements (POST /api/stocktakes/{stocktake}/approve)
     *
     * @param Request $request
     * @param Stocktake $stocktake
     * @return JsonResponse
     */
    public function approve(Request $request, Stocktake $stocktake): JsonResponse
    {
        if (!$this->isOwnerOrManager($request)) {
            return $this->errorResponse('اعتماد جرد المخزون متاح للمالك والمدير فقط.', 403);
        }

        $approved = $this->stocktakeService->approveStocktake($stocktake, $request->user());

        return $this->successResponse(
            $this->formatStocktake($approved),
            app()->getLocale() === 'en'
                ? 'Stocktake approved and inventory adjusted.'
                : 'تم اعتماد الجرد وتسوية المخزون بنجاح.'
        );
    }

    /**
     * تنسيق جلسة الجرد وبنودها بصيغة JSON موحّدة
     *
     * @param Stocktake $st
     * @return array<string, mixed>
     */
    private function formatStocktake(Stocktake $st): array
    {
        return [
            'id' => $st->id,
            'store_id' => $st->store_id,
            'branch_id' => $st->branch_id,
            'user_id' => $st->user_id,
            'user_name' => $st->user?->name ?? '-',
            'category_id' => $st->category_id,
            'category_name_ar' => $st->category?->name_ar,
            'category_name_en' => $st->category?->name_en,
            'status' => $st->status,
            'total_shortage_value' => (float) $st->total_shortage_value,
            'total_surplus_value' => (float) $st->total_surplus_value,
            'notes' => $st->notes,
            'completed_at' => $st->completed_at?->toIso8601String(),
            'created_at' => $st->created_at?->toIso8601String(),
            'items_count' => $st->items_count ?? $st->items->count(),
            'items' => $st->relationLoaded('items')
                ? $st->items->map(fn (StocktakeItem $i): array => $this->formatItem($i))->values()->all()
                : [],
        ];
    }

    /**
     * تنسيق بند جرد واحد بصيغة JSON
     *
     * @param StocktakeItem $item
     * @return array<string, mixed>
     */
    private function formatItem(StocktakeItem $item): array
    {
        return [
            'id' => $item->id,
            'stocktake_id' => $item->stocktake_id,
            'product_id' => $item->product_id,
            'product_name_ar' => $item->product?->name_ar ?? ('منتج #' . $item->product_id),
            'product_name_en' => $item->product?->name_en ?? $item->product?->name_ar ?? ('Product #' . $item->product_id),
            'barcode' => $item->product?->barcode,
            'sku' => $item->product?->sku,
            'system_quantity' => (float) $item->system_quantity,
            'actual_quantity' => (float) $item->actual_quantity,
            'difference' => (float) $item->difference,
            'unit_cost' => (float) $item->unit_cost,
            'financial_impact' => (float) $item->financial_impact,
            'reason' => $item->reason,
        ];
    }
}
