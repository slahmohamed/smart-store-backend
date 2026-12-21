<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Purchase\StorePurchaseRequest;
use App\Http\Resources\PurchaseResource;
use App\Models\Purchase;
use App\Services\PurchaseService;
use App\Support\StoreContext;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم المشتريات (PurchaseController - شاشة 9 قائمة المشتريات وشاشة 10 تفاصيل فاتورة الشراء)
 */
class PurchaseController extends Controller
{
    use ApiResponse;

    /**
     * حقن خدمة المشتريات
     */
    public function __construct(
        protected PurchaseService $purchaseService
    ) {}

    /**
     * عرض قائمة فواتير المشتريات مع إجمالي المشتريات والفلترة بحالة السداد والمورد
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : StoreContext::getBranchId();

        $baseQuery = Purchase::query()
            ->with(['supplier', 'user'])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($request->filled('search'), fn ($q) => $q->where('invoice_number', 'like', '%' . $request->query('search') . '%'))
            ->when($request->filled('payment_status'), fn ($q) => $q->where('payment_status', $request->query('payment_status')))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', (int) $request->query('supplier_id')));

        $totalPurchasesAmount = round((float) (clone $baseQuery)->sum('total_amount'), 2);
        $paginator = $baseQuery->latest('id')->paginate(min(100, max(10, (int) $request->query('per_page', 20))));

        return response()->json([
            'success' => true,
            'message' => app()->getLocale() === 'en' ? 'Purchases retrieved successfully.' : 'تم جلب المشتريات بنجاح.',
            'summary' => [
                'total_purchases' => $totalPurchasesAmount,
            ],
            'data' => PurchaseResource::collection($paginator),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    /**
     * إنشاء فاتورة مشتريات جديدة وتوريد أصنافها لدفعات المخزون
     *
     * @param StorePurchaseRequest $request
     * @return JsonResponse
     */
    public function store(StorePurchaseRequest $request): JsonResponse
    {
        $purchase = $this->purchaseService->createPurchase($request->validated(), $request->user());

        return $this->createdResponse(
            new PurchaseResource($purchase),
            app()->getLocale() === 'en' ? 'Purchase invoice recorded successfully.' : 'تم حفظ فاتورة المشتريات وتحديث المخزون بنجاح.'
        );
    }

    /**
     * عرض تفاصيل فاتورة الشراء الكاملة (شاشة 10)
     *
     * @param Purchase $purchase
     * @return JsonResponse
     */
    public function show(Purchase $purchase): JsonResponse
    {
        $purchase->load(['items.product', 'items.productBatch', 'supplier', 'user', 'branch']);

        return $this->successResponse(new PurchaseResource($purchase));
    }
}
