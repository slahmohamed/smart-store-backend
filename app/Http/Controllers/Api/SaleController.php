<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sale\StoreSaleRequest;
use App\Http\Requests\Sale\StoreSaleReturnRequest;
use App\Http\Resources\SaleResource;
use App\Http\Resources\SaleReturnResource;
use App\Models\Sale;
use App\Services\SaleService;
use App\Support\StoreContext;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم المبيعات ونقطة البيع والمرتجعات (SaleController - شاشات 6 و 7 و 8)
 * يدير استعراض الفواتير، إتمام البيع في نقطة البيع بخصم FEFO ودفع مختلط، عرض إيصال البيع، والمرتجعات.
 */
class SaleController extends Controller
{
    use ApiResponse;

    /**
     * حقن خدمة المبيعات
     */
    public function __construct(
        protected SaleService $saleService
    ) {}

    /**
     * عرض فواتير المبيعات مع إمكانية البحث برقم الفاتورة والفلترة بحالة السداد والتاريخ
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $isCashierOnly = $user !== null && $user->isCashierOnly();

        // إلزام الكاشير بفرعه ومبيعاته الشخصية فقط
        $branchId = $isCashierOnly
            ? (int) $user->branch_id
            : ($request->filled('branch_id')
                ? (int) $request->query('branch_id')
                : StoreContext::getBranchId());

        $paginator = Sale::query()
            ->select([
                'id', 'uuid', 'local_uuid', 'store_id', 'branch_id', 'device_id',
                'shift_id', 'user_id', 'customer_id', 'invoice_number', 'sequence_number',
                'status', 'payment_status', 'subtotal', 'discount_type', 'discount_value',
                'discount_amount', 'tax_amount', 'total_amount', 'paid_amount',
                'change_amount', 'remaining_amount', 'total_cost', 'total_replacement_cost',
                'profit_amount', 'notes', 'is_offline', 'client_created_at',
                'synced_at', 'clock_drift_seconds', 'created_at',
            ])
            ->with(['customer:id,name_ar,name_en,phone,is_default', 'user:id,name', 'payments'])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($isCashierOnly, fn ($q) => $q->where('user_id', $user->id))
            ->when($request->filled('search'), fn ($q) => $q->where('invoice_number', 'like', '%' . $request->query('search') . '%'))
            ->when($request->filled('payment_status'), fn ($q) => $q->where('payment_status', $request->query('payment_status')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->query('to')))
            ->latest('id')
            ->paginate(min(50, max(10, (int) $request->query('per_page', 50))));

        return $this->paginatedResponse(SaleResource::collection($paginator), $paginator);
    }

    /**
     * فحص فوري ومفهرس لرقم عملية بنكك (GET /api/sales/check-reference?reference=...)
     * يتحقق من عدم استخدام نفس رقم الإشعار مسبقاً داخل نفس المتجر قبل إتمام البيع.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function checkReference(Request $request): JsonResponse
    {
        $reference = trim((string) $request->query('reference', ''));
        $result = $this->saleService->checkBankReference($reference, $request->user());

        return $this->successResponse($result);
    }

    /**
     * إتمام عملية البيع في نقطة البيع (POS Checkout - شاشات 6 و 7) وإرجاع بيانات الإيصال (شاشة 8)
     *
     * @param StoreSaleRequest $request
     * @return JsonResponse
     */
    public function store(StoreSaleRequest $request): JsonResponse
    {
        $sale = $this->saleService->createSale($request->validated(), $request->user());

        return $this->createdResponse(
            new SaleResource($sale),
            app()->getLocale() === 'en' ? 'Sale completed successfully.' : 'تمت عملية البيع بنجاح.'
        );
    }

    /**
     * عرض تفاصيل فاتورة البيع / إيصال البيع للطباعة والمشاركة (شاشة 8)
     *
     * @param Sale $sale
     * @return JsonResponse
     */
    public function show(Request $request, Sale $sale): JsonResponse
    {
        $user = $request->user();
        // منع الكاشير من استعراض فواتير كاشير آخر أو فرع آخر
        if ($user !== null && $user->isCashierOnly() && (int) $sale->user_id !== (int) $user->id) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'You do not have permission to view another cashier\'s invoice.'
                    : 'ليس لديك الصلاحية لعرض فواتير كاشير آخر.',
                403
            );
        }

        $sale->load(['items', 'payments.paymentMethod', 'customer', 'user', 'branch', 'returns.items.product']);

        return $this->successResponse(new SaleResource($sale));
    }

    /**
     * تنفيذ مرتجع جزئي أو كلي لفاتورة بيع قائمة
     *
     * @param StoreSaleReturnRequest $request
     * @param Sale $sale
     * @return JsonResponse
     */
    public function createReturn(StoreSaleReturnRequest $request, Sale $sale): JsonResponse
    {
        $saleReturn = $this->saleService->createReturn($sale, $request->validated(), $request->user());

        return $this->createdResponse(
            new SaleReturnResource($saleReturn),
            app()->getLocale() === 'en' ? 'Sale return processed successfully.' : 'تم تسجيل مرتجع المبيعات بنجاح.'
        );
    }
}
