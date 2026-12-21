<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SaleResource;
use App\Models\Sale;
use App\Services\ReportService;
use App\Support\StoreContext;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم لوحة التحكم الرئيسية (DashboardController - شاشة 2)
 * يزود الشاشة الرئيسية بإجمالي المبيعات، نسبة النمو، الرسم البياني، ملخص الأداء، وأحدث الفواتير.
 */
class DashboardController extends Controller
{
    use ApiResponse;

    /**
     * حقن خدمة التقارير لحساب مؤشرات لوحة التحكم
     */
    public function __construct(
        protected ReportService $reportService
    ) {}

    /**
     * جلب بيانات لوحة التحكم الكاملة حسب الفترة المختارة (today, week, month, year)
     * - للمالك والمدير والمحاسب: كافة المؤشرات شاملاً الأرباح والفروع.
     * - للكاشير فقط: عدد فواتيره اليوم وإجمالي مبيعاته اليوم بدون إجمالي الربح وبدون أرقام الفروع الأخرى.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        // عزل بيانات الكاشير: مبيعاته الشخصية لليوم فقط داخل فرعه بدون إجمالي الربح أو الفروع الأخرى
        if ($user !== null && $user->isCashierOnly()) {
            $cashierBranchId = (int) $user->branch_id;
            $todayStart = now()->startOfDay();
            $todayEnd = now()->endOfDay();

            $stats = Sale::query()
                ->whereNotIn('status', [Sale::STATUS_VOIDED])
                ->where('branch_id', $cashierBranchId)
                ->where('user_id', $user->id)
                ->whereBetween('created_at', [$todayStart, $todayEnd])
                ->selectRaw('COALESCE(SUM(total_amount), 0) as total_sales, COUNT(*) as invoice_count')
                ->first();

            $todaySales = round((float) ($stats->total_sales ?? 0), 2);
            $todayCount = (int) ($stats->invoice_count ?? 0);
            $averageInvoice = $todayCount > 0 ? round($todaySales / $todayCount, 2) : 0.0;

            // أحدث 5 فواتير تخص هذا الكاشير فقط
            $recentSales = Sale::query()
                ->with(['customer', 'user'])
                ->where('branch_id', $cashierBranchId)
                ->where('user_id', $user->id)
                ->latest('id')
                ->limit(5)
                ->get();

            return $this->successResponse([
                'summary' => [
                    'period' => 'today',
                    'scope' => 'cashier_own_today',
                    'date_range' => [
                        'from' => $todayStart->toDateString(),
                        'to' => $todayEnd->toDateString(),
                    ],
                    'total_sales' => $todaySales,
                    'sales_growth_percent' => 0.0,
                    'invoice_count' => $todayCount,
                    'invoice_count_growth_percent' => 0.0,
                    'average_invoice' => $averageInvoice,
                    'average_invoice_growth_percent' => 0.0,
                    'low_stock_products' => 0,
                    'chart' => [[
                        'date' => $todayStart->toDateString(),
                        'label' => $todayStart->translatedFormat('D'),
                        'sales' => $todaySales,
                        'count' => $todayCount,
                    ]],
                ],
                'recent_sales' => SaleResource::collection($recentSales),
            ]);
        }

        $period = (string) $request->query('period', 'week');
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : StoreContext::getBranchId();

        $summary = $this->reportService->getDashboardSummary($branchId, $period);

        // جلب آخر 5 فواتير للعرض السريع في اللوحة
        $recentSales = Sale::query()
            ->with(['customer', 'user'])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->latest('id')
            ->limit(5)
            ->get();

        return $this->successResponse([
            'summary' => $summary,
            'recent_sales' => SaleResource::collection($recentSales),
        ]);
    }
}
