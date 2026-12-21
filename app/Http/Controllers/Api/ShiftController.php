<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\CloseShiftRequest;
use App\Http\Requests\Finance\OpenShiftRequest;
use App\Http\Resources\ShiftResource;
use App\Models\Shift;
use App\Services\FinanceService;
use App\Support\StoreContext;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم الورديات (ShiftController)
 * يدير عرض الورديات، استعلام الوردية المفتوحة الحالية، فتح وردية جديدة، وإغلاق وجرد الصندوق.
 */
class ShiftController extends Controller
{
    use ApiResponse;

    /**
     * حقن الخدمة المالية لإدارة الورديات داخل المعاملات المقفولة
     */
    public function __construct(
        protected FinanceService $financeService
    ) {}

    /**
     * عرض سجل الورديات في المتجر أو الفرع
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : StoreContext::getBranchId();

        $paginator = Shift::query()
            ->with(['user', 'branch'])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->latest('id')
            ->paginate(min(100, max(10, (int) $request->query('per_page', 20))));

        return $this->paginatedResponse(ShiftResource::collection($paginator), $paginator);
    }

    /**
     * استرجاع الوردية المفتوحة حالياً للمستخدم المصادق عليه في الفرع النشط
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function current(Request $request): JsonResponse
    {
        $branchId = StoreContext::getBranchId() ?? (int) $request->user()->branch_id;

        $shift = Shift::query()
            ->with(['user', 'branch'])
            ->where('branch_id', $branchId)
            ->where('user_id', $request->user()->id)
            ->open()
            ->latest('id')
            ->first();

        return $this->successResponse($shift ? new ShiftResource($shift) : null);
    }

    /**
     * فتح وردية كاشير جديدة
     *
     * @param OpenShiftRequest $request
     * @return JsonResponse
     */
    public function open(OpenShiftRequest $request): JsonResponse
    {
        $shift = $this->financeService->openShift($request->validated(), $request->user());

        return $this->createdResponse(new ShiftResource($shift));
    }

    /**
     * إغلاق وردية مفتوحة وحساب العجز أو الفائض النقدي
     *
     * @param CloseShiftRequest $request
     * @param Shift $shift
     * @return JsonResponse
     */
    public function close(CloseShiftRequest $request, Shift $shift): JsonResponse
    {
        $closed = $this->financeService->closeShift($shift, $request->validated(), $request->user());

        return $this->successResponse(new ShiftResource($closed));
    }
}
