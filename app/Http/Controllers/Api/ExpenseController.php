<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreExpenseRequest;
use App\Http\Resources\ExpenseResource;
use App\Models\Expense;
use App\Services\FinanceService;
use App\Support\StoreContext;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم المصروفات التشغيلية (ExpenseController)
 */
class ExpenseController extends Controller
{
    use ApiResponse;

    /**
     * حقن الخدمة المالية
     */
    public function __construct(
        protected FinanceService $financeService
    ) {}

    /**
     * عرض المصروفات التشغيلية مع إمكانية التصفية بالتاريخ والفرع
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : StoreContext::getBranchId();

        $paginator = Expense::query()
            ->select([
                'id', 'uuid', 'local_uuid', 'store_id', 'branch_id', 'shift_id',
                'user_id', 'expense_type', 'category_ar', 'category_en',
                'title_ar', 'title_en', 'amount', 'payment_method',
                'reference_number', 'expense_date', 'notes', 'created_at',
            ])
            ->with(['user:id,name'])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($request->filled('expense_type'), fn ($q) => $q->where('expense_type', (string) $request->query('expense_type')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('expense_date', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('expense_date', '<=', $request->query('to')))
            ->latest('expense_date')
            ->latest('id')
            ->paginate(min(50, max(10, (int) $request->query('per_page', 50))));

        // حساب التكلفة التشغيلية اليومية للمتجر = (مجموع المصروفات الشهرية الثابتة ÷ 30) + مصروفات اليوم
        $fixedMonthlyTotal = round((float) Expense::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where('expense_type', Expense::TYPE_FIXED_MONTHLY)
            ->sum('amount'), 2);
        $fixedDailyShare = round($fixedMonthlyTotal / 30, 2);
        $todayDailyExpenses = round((float) Expense::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where('expense_type', Expense::TYPE_DAILY)
            ->whereDate('expense_date', now()->toDateString())
            ->sum('amount'), 2);
        $dailyOperatingCost = round($fixedDailyShare + $todayDailyExpenses, 2);

        return $this->successResponse([
            'items' => ExpenseResource::collection($paginator),
            'operating_cost_summary' => [
                'fixed_monthly_total' => $fixedMonthlyTotal,
                'fixed_daily_share' => $fixedDailyShare,
                'today_daily_expenses' => $todayDailyExpenses,
                'daily_operating_cost' => $dailyOperatingCost,
            ],
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * تسجيل مصروف تشغيلي جديد
     *
     * @param StoreExpenseRequest $request
     * @return JsonResponse
     */
    public function store(StoreExpenseRequest $request): JsonResponse
    {
        $expense = $this->financeService->recordExpense($request->validated(), $request->user());

        return $this->createdResponse(new ExpenseResource($expense));
    }

    /**
     * حذف مصروف بشكل ناعم (SoftDelete)
     *
     * @param Expense $expense
     * @return JsonResponse
     */
    public function destroy(Expense $expense): JsonResponse
    {
        $expense->delete();

        return $this->successResponse(null);
    }
}
