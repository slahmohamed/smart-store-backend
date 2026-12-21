<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\InventoryService;
use App\Services\ReportService;
use App\Support\StoreContext;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم التقارير ومركز ذكاء رأس المال (ReportController - شاشات 11 و 12 و 13)
 * يغطي كافة التقارير السبعة الظاهرة في شاشة التقارير: المبيعات، الأرباح والخسائر، المخزون،
 * حركة المنتجات، المشتريات، العملاء والموردين، ومركز ذكاء رأس المال.
 */
class ReportController extends Controller
{
    use ApiResponse;

    /**
     * حقن خدمتي التقارير والمخزون
     */
    public function __construct(
        protected ReportService $reportService,
        protected InventoryService $inventoryService
    ) {}

    /**
     * تقرير المبيعات التفصيلي (شاشة 12)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function sales(Request $request): JsonResponse
    {
        return $this->successResponse($this->reportService->getSalesReport([
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'branch_id' => $request->filled('branch_id') ? (int) $request->query('branch_id') : StoreContext::getBranchId(),
            'user_id' => $request->query('user_id'),
        ]));
    }

    /**
     * دفتر اليومية التفصيلي للمبيعات (GET /api/reports/daily-ledger?date=YYYY-MM-DD)
     * يعيد كل عملية بيع مرتبة زمنياً بتفاصيل الساعة، الصنف، الكمية، البائع، الأصلي، الخصم، والنهائي مع إجمالي اليوم.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function dailyLedger(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : StoreContext::getBranchId();

        return $this->successResponse(
            $this->reportService->getDailyLedgerReport(
                $request->query('date') ? (string) $request->query('date') : null,
                $branchId
            )
        );
    }

    /**
     * تقرير الأرباح والخسائر (شاشة 11)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function profitAndLoss(Request $request): JsonResponse
    {
        return $this->successResponse($this->reportService->getProfitAndLossReport([
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'branch_id' => $request->filled('branch_id') ? (int) $request->query('branch_id') : StoreContext::getBranchId(),
        ]));
    }

    /**
     * مركز ذكاء رأس المال (شاشة 13 - Capital Intelligence)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function capitalIntelligence(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : StoreContext::getBranchId();

        return $this->successResponse($this->reportService->getCapitalIntelligenceReport($branchId));
    }

    /**
     * تقرير المخزون الشامل والتنبيهات (شاشة 11)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function inventory(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : StoreContext::getBranchId();

        return $this->successResponse([
            'summary' => $this->inventoryService->getInventorySummary($branchId),
            'alerts' => $this->inventoryService->getStockAlerts($branchId),
        ]);
    }

    /**
     * تقرير حركة المنتجات التفصيلي (شاشة 11)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function productMovements(Request $request): JsonResponse
    {
        return $this->successResponse($this->reportService->getProductMovementsReport([
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'branch_id' => $request->filled('branch_id') ? (int) $request->query('branch_id') : StoreContext::getBranchId(),
            'product_id' => $request->query('product_id'),
        ]));
    }

    /**
     * تقرير المشتريات التفصيلي (شاشة 11)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function purchases(Request $request): JsonResponse
    {
        return $this->successResponse($this->reportService->getPurchasesReport([
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'branch_id' => $request->filled('branch_id') ? (int) $request->query('branch_id') : StoreContext::getBranchId(),
        ]));
    }

    /**
     * تقرير العملاء والموردين والذمم المدينة والدائنة (شاشة 11)
     *
     * @return JsonResponse
     */
    public function customersSuppliers(): JsonResponse
    {
        return $this->successResponse($this->reportService->getCustomersSuppliersReport());
    }
}
