<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreDebtPaymentRequest;
use App\Http\Resources\DebtPaymentResource;
use App\Models\DebtPayment;
use App\Services\FinanceService;
use App\Support\StoreContext;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم سندات سداد وتحصيل الديون (DebtPaymentController)
 * يدير استعراض وتسجيل تحصيلات ديون العملاء وسداد مستحقات الموردين.
 */
class DebtPaymentController extends Controller
{
    use ApiResponse;

    /**
     * حقن الخدمة المالية لتنفيذ قيود السداد بأمان
     */
    public function __construct(
        protected FinanceService $financeService
    ) {}

    /**
     * عرض سجل سندات سداد الديون مع الفلترة حسب الاتجاه (عملاء / موردين)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : StoreContext::getBranchId();

        $paginator = DebtPayment::query()
            ->with(['payable', 'user'])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($request->filled('direction'), fn ($q) => $q->where('direction', $request->query('direction')))
            ->latest('id')
            ->paginate(min(100, max(10, (int) $request->query('per_page', 20))));

        return $this->paginatedResponse(DebtPaymentResource::collection($paginator), $paginator);
    }

    /**
     * تسجيل سند تحصيل دين من عميل أو سداد مستحق لمورد
     *
     * @param StoreDebtPaymentRequest $request
     * @return JsonResponse
     */
    public function store(StoreDebtPaymentRequest $request): JsonResponse
    {
        $payment = $this->financeService->recordDebtPayment($request->validated(), $request->user());

        return $this->createdResponse(new DebtPaymentResource($payment));
    }
}
