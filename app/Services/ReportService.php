<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\StockMovement;
use App\Models\StoreSetting;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * خدمة التقارير والتحليلات المالية (ReportService)
 * تغذي شاشة لوحة التحكم الرئيسية (شاشة 2)، قائمة التقارير (شاشة 11)،
 * تقرير المبيعات التفصيلي (شاشة 12)، ومركز ذكاء رأس المال (شاشة 13) بدقة محاسبية عالية.
 */
class ReportService
{
    /**
     * حقن خدمة المخزون لاستخدام ملخصات وتنبيهات المخزون داخل لوحة التحكم والتقارير
     */
    public function __construct(
        protected InventoryService $inventoryService
    ) {}

    /**
     * بيانات لوحة التحكم الرئيسية (شاشة 2): إجمالي المبيعات، نسبة النمو، منحنى الأسبوع/الشهر،
     * ملخص الأداء (إجمالي الربح، عدد الفواتير، متوسط الفاتورة، منتجات منخفضة المخزون).
     *
     * @param int|null $branchId معرّف الفرع
     * @param string $period الفترة (today, week, month, year)
     * @return array<string, mixed>
     */
    public function getDashboardSummary(?int $branchId = null, string $period = 'week'): array
    {
        [$start, $end, $prevStart, $prevEnd] = $this->resolvePeriodRange($period);

        $baseQuery = fn () => Sale::query()
            ->whereNotIn('status', [Sale::STATUS_VOIDED])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId));

        // إحصائيات الفترة الحالية
        $currentStats = $baseQuery()
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_sales, COALESCE(SUM(profit_amount), 0) as total_profit, COUNT(*) as invoice_count')
            ->first();

        // إحصائيات الفترة السابقة لحساب نسبة النمو (+/- %)
        $prevStats = $baseQuery()
            ->whereBetween('created_at', [$prevStart, $prevEnd])
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_sales, COALESCE(SUM(profit_amount), 0) as total_profit, COUNT(*) as invoice_count')
            ->first();

        $totalSales = round((float) ($currentStats->total_sales ?? 0), 2);
        $totalProfit = round((float) ($currentStats->total_profit ?? 0), 2);
        $invoiceCount = (int) ($currentStats->invoice_count ?? 0);
        $averageInvoice = $invoiceCount > 0 ? round($totalSales / $invoiceCount, 2) : 0.0;

        $prevSales = (float) ($prevStats->total_sales ?? 0);
        $prevProfit = (float) ($prevStats->total_profit ?? 0);
        $prevCount = (int) ($prevStats->invoice_count ?? 0);
        $prevAvg = $prevCount > 0 ? ($prevSales / $prevCount) : 0.0;

        // بناء نقاط الرسم البياني اليومية للفترة الحالية
        $dailyRows = $baseQuery()
            ->whereBetween('created_at', [$start, $end])
            ->get(['created_at', 'total_amount', 'profit_amount'])
            ->groupBy(fn (Sale $sale) => $sale->created_at->toDateString());

        $chartPoints = [];
        $cursor = $start->copy()->startOfDay();
        $endDay = $end->copy()->startOfDay();
        while ($cursor->lte($endDay)) {
            $dateKey = $cursor->toDateString();
            $daySales = $dailyRows->get($dateKey, collect());
            $chartPoints[] = [
                'date' => $dateKey,
                'label' => $cursor->translatedFormat('D'),
                'sales' => round((float) $daySales->sum('total_amount'), 2),
                'profit' => round((float) $daySales->sum('profit_amount'), 2),
                'count' => $daySales->count(),
            ];
            $cursor->addDay();
        }

        $inventorySummary = $this->inventoryService->getInventorySummary($branchId);

        return [
            'period' => $period,
            'date_range' => [
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
            ],
            'total_sales' => $totalSales,
            'sales_growth_percent' => $this->growthPercent($totalSales, $prevSales),
            'total_profit' => $totalProfit,
            'profit_growth_percent' => $this->growthPercent($totalProfit, $prevProfit),
            'invoice_count' => $invoiceCount,
            'invoice_count_growth_percent' => $this->growthPercent($invoiceCount, $prevCount),
            'average_invoice' => $averageInvoice,
            'average_invoice_growth_percent' => $this->growthPercent($averageInvoice, $prevAvg),
            'low_stock_products' => $inventorySummary['low_stock_count'] + $inventorySummary['out_of_stock_count'],
            'expiring_soon_batches' => $inventorySummary['expiring_soon_count'],
            'chart' => $chartPoints,
        ];
    }

    /**
     * تقرير المبيعات التفصيلي (شاشة 12): إجمالي المبيعات، نسبة النمو، المنحنى البياني،
     * عدد الفواتير، متوسط الفاتورة، أعلى يوم، أقل يوم، وتوزيع طرق الدفع.
     *
     * @param array<string, mixed> $filters فلاتر التاريخ والفرع والكاشير
     * @return array<string, mixed>
     */
    public function getSalesReport(array $filters = []): array
    {
        $from = !empty($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : now()->subDays(29)->startOfDay();
        $to = !empty($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : now()->endOfDay();
        $branchId = isset($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        $sales = Sale::query()
            ->whereNotIn('status', [Sale::STATUS_VOIDED])
            ->whereBetween('created_at', [$from, $to])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when(!empty($filters['user_id']), fn ($q) => $q->where('user_id', (int) $filters['user_id']))
            ->get();

        // حساب الفترة المماثلة السابقة لمعرفة نسبة التغير
        $daysSpan = max(1, (int) $from->diffInDays($to) + 1);
        $prevFrom = $from->copy()->subDays($daysSpan);
        $prevTo = $from->copy()->subSecond();

        $prevSalesTotal = (float) Sale::query()
            ->whereNotIn('status', [Sale::STATUS_VOIDED])
            ->whereBetween('created_at', [$prevFrom, $prevTo])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->sum('total_amount');

        $totalSales = round((float) $sales->sum('total_amount'), 2);
        $totalProfit = round((float) $sales->sum('profit_amount'), 2);
        $invoiceCount = $sales->count();
        $averageInvoice = $invoiceCount > 0 ? round($totalSales / $invoiceCount, 2) : 0.0;

        // تجميع المبيعات يومياً لإيجاد أعلى يوم وأقل يوم وبناء الرسم البياني
        $dailyGroups = $sales->groupBy(fn (Sale $s) => $s->created_at->toDateString())
            ->map(fn ($group, $date) => [
                'date' => $date,
                'total' => round((float) $group->sum('total_amount'), 2),
                'profit' => round((float) $group->sum('profit_amount'), 2),
                'count' => $group->count(),
            ])
            ->sortBy('date')
            ->values();

        $highestDay = $dailyGroups->sortByDesc('total')->first();
        $lowestDay = $dailyGroups->sortBy('total')->first();

        // توزيع المبيعات حسب وسيلة الدفع (نقداً، بنكك، بطاقة، آجل)
        $paymentBreakdown = SalePayment::query()
            ->whereIn('sale_id', $sales->pluck('id'))
            ->selectRaw('method_type, COALESCE(SUM(amount), 0) as total_amount, COUNT(*) as count')
            ->groupBy('method_type')
            ->get()
            ->map(fn ($row) => [
                'method_type' => $row->method_type,
                'total_amount' => round((float) $row->total_amount, 2),
                'count' => (int) $row->count,
            ]);

        // حساب التكلفة التشغيلية + التقييم بالعملة الصعبة + صافي الربح الحقيقي بعد التضخم
        $financialMetrics = $this->computeMacroFinancialMetrics(
            localSales: $totalSales,
            grossProfit: $totalProfit,
            from: $from,
            to: $to,
            branchId: $branchId
        );

        return [
            'date_range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'total_sales' => $totalSales,
            'total_profit' => $totalProfit,
            'growth_percent' => $this->growthPercent($totalSales, $prevSalesTotal),
            'invoice_count' => $invoiceCount,
            'average_invoice' => $averageInvoice,
            'highest_day' => $highestDay,
            'lowest_day' => $lowestDay,
            'daily_series' => $dailyGroups,
            'payment_breakdown' => $paymentBreakdown,
            'financial_intelligence' => $financialMetrics,
        ];
    }

    /**
     * دفتر اليومية التفصيلي (Daily Ledger - GET /api/reports/daily-ledger?date=YYYY-MM-DD)
     * يعيد قائمة مرتبة زمنياً بكل عملية بيع تمت خلال اليوم بتفاصيل الساعة، الصنف، الكمية،
     * البائع/الكاشير، السعر الأصلي، الخصم، والسعر النهائي، مع إجمالي اليوم لجميع النوافذ.
     *
     * @param string|null $date التاريخ المطلوب بصيغة YYYY-MM-DD (الافتراضي اليوم)
     * @param int|null $branchId معرّف الفرع اختيارياً
     * @return array<string, mixed>
     */
    public function getDailyLedgerReport(?string $date = null, ?int $branchId = null): array
    {
        $targetDay = !empty($date) ? Carbon::parse($date) : now();
        $dayStart = $targetDay->copy()->startOfDay();
        $dayEnd = $targetDay->copy()->endOfDay();

        $sales = Sale::query()
            ->with(['items', 'user:id,name', 'customer:id,name_ar,name_en'])
            ->whereNotIn('status', [Sale::STATUS_VOIDED])
            ->whereBetween('created_at', [$dayStart, $dayEnd])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $entries = [];
        $totalItemsCount = 0.0;
        $totalDiscounts = 0.0;
        $totalSales = 0.0;
        $totalProfit = 0.0;

        foreach ($sales as $sale) {
            $totalSales += (float) $sale->total_amount;
            $totalProfit += (float) $sale->profit_amount;
            $totalDiscounts += (float) $sale->discount_amount;
            $timeLabel = $sale->created_at?->format('H:i') ?? '--:--';
            $cashierName = $sale->user?->name ?? '-';

            foreach ($sale->items as $item) {
                $qty = (float) $item->quantity;
                $originalPrice = (float) ($item->original_price > 0 ? $item->original_price : $item->unit_price);
                $finalUnitPrice = (float) $item->unit_price;
                $itemDiscount = (float) $item->discount_amount;
                $totalItemsCount += $qty;
                $totalDiscounts += $itemDiscount;

                $entries[] = [
                    'sale_id' => $sale->id,
                    'invoice_number' => $sale->invoice_number,
                    'time' => $timeLabel,
                    'created_at' => $sale->created_at?->toIso8601String(),
                    'product_id' => $item->product_id,
                    'product_name_ar' => $item->product_name_ar,
                    'product_name_en' => $item->product_name_en,
                    'unit_name_ar' => $item->unit_name_ar,
                    'quantity' => round($qty, 3),
                    'cashier_name' => $cashierName,
                    'customer_name' => $sale->customer?->name_ar ?? 'عميل نقدي افتراضي',
                    'original_price' => round($originalPrice, 2),
                    'discount_amount' => round($itemDiscount, 2),
                    'final_unit_price' => round($finalUnitPrice, 2),
                    'line_total' => round((float) $item->line_total, 2),
                ];
            }
        }

        // حساب التكلفة التشغيلية لهذا اليوم = (المصروفات الشهرية الثابتة ÷ 30) + مصروفات هذا اليوم
        $operating = $this->calculateOperatingCost($branchId, $dayStart, $dayEnd);
        $netOperatingProfit = round($totalProfit - $operating['period_operating_cost'], 2);

        return [
            'date' => $targetDay->toDateString(),
            'entries' => $entries,
            'totals' => [
                'total_sales' => round($totalSales, 2),
                'total_discounts' => round($totalDiscounts, 2),
                'total_invoices' => $sales->count(),
                'total_items_count' => round($totalItemsCount, 3),
                'gross_profit' => round($totalProfit, 2),
                'daily_operating_cost' => $operating['daily_operating_cost'],
                'net_operating_profit' => $netOperatingProfit,
            ],
        ];
    }

    /**
     * حساب التكلفة التشغيلية اليومية وللفترة:
     * التكلفة التشغيلية اليومية = (مجموع المصروفات الشهرية الثابتة ÷ 30) + المصروفات اليومية.
     *
     * @param int|null $branchId
     * @param Carbon $from
     * @param Carbon $to
     * @return array<string, float>
     */
    public function calculateOperatingCost(?int $branchId, Carbon $from, Carbon $to): array
    {
        $days = max(1, (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1);

        $fixedMonthlyTotal = round((float) Expense::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where('expense_type', Expense::TYPE_FIXED_MONTHLY)
            ->sum('amount'), 2);

        $fixedDailyShare = round($fixedMonthlyTotal / 30, 2);

        $dailyExpensesInPeriod = round((float) Expense::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where(function ($q): void {
                $q->where('expense_type', Expense::TYPE_DAILY)
                    ->orWhereNull('expense_type');
            })
            ->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])
            ->sum('amount'), 2);

        $avgDailyVar = round($dailyExpensesInPeriod / $days, 2);
        $dailyOperatingCost = round($fixedDailyShare + $avgDailyVar, 2);
        $periodOperatingCost = round(($fixedDailyShare * $days) + $dailyExpensesInPeriod, 2);

        return [
            'fixed_monthly_total' => $fixedMonthlyTotal,
            'fixed_daily_share' => $fixedDailyShare,
            'daily_expenses_in_period' => $dailyExpensesInPeriod,
            'daily_operating_cost' => $dailyOperatingCost,
            'period_operating_cost' => $periodOperatingCost,
        ];
    }

    /**
     * حساب مؤشرات العملة الصعبة (USD/EUR/GBP) وصافي الربح الحقيقي بعد خصم التضخم ومؤشر القوة الشرائية
     *
     * @param float $localSales
     * @param float $grossProfit
     * @param Carbon $from
     * @param Carbon $to
     * @param int|null $branchId
     * @return array<string, mixed>
     */
    protected function computeMacroFinancialMetrics(
        float $localSales,
        float $grossProfit,
        Carbon $from,
        Carbon $to,
        ?int $branchId
    ): array {
        $setting = StoreSetting::query()->first();
        $secondaryCurrency = (string) ($setting?->secondary_currency ?: 'USD');
        $exchangeRate = max(0.0001, (float) ($setting?->exchange_rate ?: 2500.0));
        $inflationRate = max(0.0, (float) ($setting?->inflation_rate ?: 0.0));

        $operating = $this->calculateOperatingCost($branchId, $from, $to);
        $netOperatingProfit = round($grossProfit - $operating['period_operating_cost'], 2);

        $inventorySummary = $this->inventoryService->getInventorySummary($branchId);
        $inventoryValueLocal = (float) $inventorySummary['inventory_value'];

        // التقييم بالعملة الصعبة المرجعية: value_in_secondary_currency = local_value / exchange_rate
        $salesSecondary = round($localSales / $exchangeRate, 2);
        $inventorySecondary = round($inventoryValueLocal / $exchangeRate, 2);
        $netProfitSecondary = round($netOperatingProfit / $exchangeRate, 2);

        // حساب صافي الربح الحقيقي بعد خصم أثر التضخم ومقارنة نمو القوة الشرائية لرأس المال
        $capitalBase = max($inventoryValueLocal, $localSales, 1.0);
        $inflationErosion = round($capitalBase * ($inflationRate / 100), 2);
        $realNetProfitAfterInflation = round($netOperatingProfit - $inflationErosion, 2);
        $realReturnPercent = round(($realNetProfitAfterInflation / $capitalBase) * 100, 2);

        $purchasingPowerStatus = match (true) {
            $realNetProfitAfterInflation > 0 => 'growing',
            $realNetProfitAfterInflation < 0 => 'eroding',
            default => 'stable',
        };

        $noteAr = match ($purchasingPowerStatus) {
            'growing' => 'القوة الشرائية لرأس المال تنمو بشكل حقيقي فوق معدل التضخم.',
            'eroding' => 'تنبيه: القوة الشرائية لرأس المال تتآكل مقارنة بمعدل التضخم المدخل، يُنصح بمراجعة التسعير.',
            default => 'القوة الشرائية لرأس المال مستقرة عند نقطة التعادل مع التضخم.',
        };

        $noteEn = match ($purchasingPowerStatus) {
            'growing' => 'Capital purchasing power is growing in real terms above inflation.',
            'eroding' => 'Warning: Capital purchasing power is eroding relative to inflation. Review pricing.',
            default => 'Capital purchasing power is breaking even with inflation.',
        };

        return [
            'secondary_currency' => $secondaryCurrency,
            'exchange_rate' => round($exchangeRate, 4),
            'inflation_rate' => round($inflationRate, 2),
            'daily_operating_cost' => $operating['daily_operating_cost'],
            'period_operating_cost' => $operating['period_operating_cost'],
            'fixed_monthly_expenses' => $operating['fixed_monthly_total'],
            'fixed_daily_share' => $operating['fixed_daily_share'],
            'net_operating_profit' => $netOperatingProfit,
            'sales_in_secondary_currency' => $salesSecondary,
            'inventory_value_local' => round($inventoryValueLocal, 2),
            'inventory_in_secondary_currency' => $inventorySecondary,
            'net_profit_in_secondary_currency' => $netProfitSecondary,
            'inflation_erosion_amount' => $inflationErosion,
            'real_net_profit_after_inflation' => $realNetProfitAfterInflation,
            'real_return_percent' => $realReturnPercent,
            'purchasing_power_status' => $purchasingPowerStatus,
            'purchasing_power_note_ar' => $noteAr,
            'purchasing_power_note_en' => $noteEn,
        ];
    }

    /**
     * مركز ذكاء رأس المال (شاشة 13 - Capital Intelligence)
     * يحمي التاجر من تآكل رأس المال بسبب التضخم عبر مقارنة:
     * - قيمة المخزون بالتكلفة التاريخية (Historical Cost)
     * - قيمة المخزون بسعر الاستبدال الحالي بالسوق (Replacement Cost)
     * - الربح المحقق مقابل الربح غير المحقق (إعادة التقييم)
     * - نسبة الحفاظ على رأس المال (%) وحالة الصحة المالية
     *
     * @param int|null $branchId معرّف الفرع
     * @return array<string, mixed>
     */
    public function getCapitalIntelligenceReport(?int $branchId = null): array
    {
        $batches = ProductBatch::query()
            ->with('product:id,name_ar,name_en,sku,cost_price,sale_price,replacement_price')
            ->where('is_active', true)
            ->where('remaining_quantity', '>', 0)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->get();

        $historicalInventoryValue = 0.0;
        $replacementInventoryValue = 0.0;
        $retailInventoryValue = 0.0;
        $productAnalysis = [];

        foreach ($batches as $batch) {
            $qty = (float) $batch->remaining_quantity;
            $histCost = (float) $batch->cost_price;
            $repCost = (float) ($batch->replacement_price ?: ($batch->product?->replacement_price ?? $histCost));
            $salePrice = (float) ($batch->product?->sale_price ?? $repCost);

            $lineHist = $qty * $histCost;
            $lineRep = $qty * $repCost;
            $lineRetail = $qty * $salePrice;

            $historicalInventoryValue += $lineHist;
            $replacementInventoryValue += $lineRep;
            $retailInventoryValue += $lineRetail;

            $pid = $batch->product_id;
            if (!isset($productAnalysis[$pid])) {
                $productAnalysis[$pid] = [
                    'product_id' => $pid,
                    'name_ar' => $batch->product?->name_ar,
                    'name_en' => $batch->product?->name_en,
                    'localized_name' => $batch->product?->localized_name,
                    'quantity' => 0.0,
                    'historical_value' => 0.0,
                    'replacement_value' => 0.0,
                    'retail_value' => 0.0,
                ];
            }

            $productAnalysis[$pid]['quantity'] = round($productAnalysis[$pid]['quantity'] + $qty, 2);
            $productAnalysis[$pid]['historical_value'] = round($productAnalysis[$pid]['historical_value'] + $lineHist, 2);
            $productAnalysis[$pid]['replacement_value'] = round($productAnalysis[$pid]['replacement_value'] + $lineRep, 2);
            $productAnalysis[$pid]['retail_value'] = round($productAnalysis[$pid]['retail_value'] + $lineRetail, 2);
        }

        // حساب الربح المحقق الفعلي وتكلفة الاستبدال للمبيعات المنفذة
        $salesAgg = Sale::query()
            ->whereNotIn('status', [Sale::STATUS_VOIDED])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->selectRaw('COALESCE(SUM(total_amount), 0) as revenue, COALESCE(SUM(total_cost), 0) as historical_cogs, COALESCE(SUM(total_replacement_cost), 0) as replacement_cogs, COALESCE(SUM(profit_amount), 0) as realized_profit')
            ->first();

        $totalRevenue = round((float) ($salesAgg->revenue ?? 0), 2);
        $replacementCogs = round((float) ($salesAgg->replacement_cogs ?? 0), 2);
        $realizedProfit = round((float) ($salesAgg->realized_profit ?? 0), 2);

        // الربح غير المحقق (فارق إعادة تقييم المخزون بسعر الاستبدال الحالي مقابل التكلفة التاريخية)
        $unrealizedProfit = round($replacementInventoryValue - $historicalInventoryValue, 2);

        // صافي ذمم العملاء والموردين
        $customerReceivables = round((float) Customer::query()->sum('current_balance'), 2);
        $supplierPayables = round((float) Supplier::query()->sum('current_balance'), 2);

        // رأس المال الحالي المقدر بسعر الاستبدال مع صافي الذمم
        $currentCapital = round($replacementInventoryValue + $customerReceivables - $supplierPayables, 2);

        // نسبة الحفاظ على رأس المال: مقارنة الإيراد + قيمة المخزون بالاستبدال مقابل تكلفة إعادة الشراء الكلية
        $denominator = $replacementInventoryValue + $replacementCogs;
        $preservationRatio = $denominator > 0
            ? round(min(100, max(0, (($historicalInventoryValue + $totalRevenue) / $denominator) * 100)), 1)
            : 100.0;

        $healthStatus = match (true) {
            $preservationRatio >= 85 => 'good',
            $preservationRatio >= 65 => 'warning',
            default => 'critical',
        };

        // إضافة التقييم بالعملة الصعبة ومؤشر القوة الشرائية بعد التضخم لمركز ذكاء رأس المال
        $setting = StoreSetting::query()->first();
        $secondaryCurrency = (string) ($setting?->secondary_currency ?: 'USD');
        $exchangeRate = max(0.0001, (float) ($setting?->exchange_rate ?: 2500.0));
        $inflationRate = max(0.0, (float) ($setting?->inflation_rate ?: 0.0));
        $inflationAdjustedProfit = round($realizedProfit - ($currentCapital * ($inflationRate / 100)), 2);

        return [
            'current_capital' => $currentCapital,
            'current_capital_secondary' => round($currentCapital / $exchangeRate, 2),
            'secondary_currency' => $secondaryCurrency,
            'exchange_rate' => round($exchangeRate, 4),
            'inflation_rate' => round($inflationRate, 2),
            'real_profit_after_inflation' => $inflationAdjustedProfit,
            'purchasing_power_status' => $inflationAdjustedProfit > 0 ? 'growing' : ($inflationAdjustedProfit < 0 ? 'eroding' : 'stable'),
            'historical_inventory_value' => round($historicalInventoryValue, 2),
            'replacement_inventory_value' => round($replacementInventoryValue, 2),
            'replacement_inventory_secondary' => round($replacementInventoryValue / $exchangeRate, 2),
            'retail_inventory_value' => round($retailInventoryValue, 2),
            'realized_profit' => $realizedProfit,
            'unrealized_profit' => $unrealizedProfit,
            'customer_receivables' => $customerReceivables,
            'supplier_payables' => $supplierPayables,
            'capital_preservation_ratio' => $preservationRatio,
            'health_status' => $healthStatus,
            'products_breakdown' => array_values($productAnalysis),
        ];
    }

    /**
     * تقرير الأرباح والخسائر (شاشة 11 - Profit & Loss)
     *
     * @param array<string, mixed> $filters فلاتر الفترة والفرع
     * @return array<string, mixed>
     */
    public function getProfitAndLossReport(array $filters = []): array
    {
        $from = !empty($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : now()->startOfMonth();
        $to = !empty($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : now()->endOfDay();
        $branchId = isset($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        $salesAgg = Sale::query()
            ->whereNotIn('status', [Sale::STATUS_VOIDED])
            ->whereBetween('created_at', [$from, $to])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->selectRaw('COALESCE(SUM(total_amount), 0) as revenue, COALESCE(SUM(discount_amount), 0) as discounts, COALESCE(SUM(total_cost), 0) as cogs')
            ->first();

        $returnsTotal = round((float) SaleReturn::query()
            ->where('status', SaleReturn::STATUS_COMPLETED)
            ->whereBetween('created_at', [$from, $to])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->sum('total_amount'), 2);

        $operating = $this->calculateOperatingCost($branchId, $from, $to);
        $expensesTotal = $operating['period_operating_cost'];

        $grossRevenue = round((float) ($salesAgg->revenue ?? 0), 2);
        $netRevenue = round($grossRevenue - $returnsTotal, 2);
        $cogs = round((float) ($salesAgg->cogs ?? 0), 2);
        $grossProfit = round($netRevenue - $cogs, 2);
        $netProfit = round($grossProfit - $expensesTotal, 2);
        $profitMargin = $netRevenue > 0 ? round(($netProfit / $netRevenue) * 100, 2) : 0.0;
        $macro = $this->computeMacroFinancialMetrics($netRevenue, $grossProfit, $from, $to, $branchId);

        return [
            'date_range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'gross_revenue' => $grossRevenue,
            'returns_total' => $returnsTotal,
            'net_revenue' => $netRevenue,
            'discounts_total' => round((float) ($salesAgg->discounts ?? 0), 2),
            'cost_of_goods_sold' => $cogs,
            'gross_profit' => $grossProfit,
            'operating_expenses' => $expensesTotal,
            'daily_operating_cost' => $operating['daily_operating_cost'],
            'net_profit' => $netProfit,
            'profit_margin_percent' => $profitMargin,
            'financial_intelligence' => $macro,
        ];
    }

    /**
     * تقرير المشتريات والموردين والعملاء وحركة المنتجات (شاشة 11)
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getPurchasesReport(array $filters = []): array
    {
        $from = !empty($filters['from']) ? Carbon::parse($filters['from'])->toDateString() : now()->startOfMonth()->toDateString();
        $to = !empty($filters['to']) ? Carbon::parse($filters['to'])->toDateString() : now()->toDateString();
        $branchId = isset($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        $purchases = Purchase::query()
            ->with('supplier:id,name_ar,name_en')
            ->whereBetween('purchase_date', [$from, $to])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->get();

        return [
            'date_range' => ['from' => $from, 'to' => $to],
            'total_purchases' => round((float) $purchases->sum('total_amount'), 2),
            'total_paid' => round((float) $purchases->sum('paid_amount'), 2),
            'total_remaining' => round((float) $purchases->sum('remaining_amount'), 2),
            'invoices_count' => $purchases->count(),
            'by_status' => [
                'paid' => $purchases->where('payment_status', Purchase::PAYMENT_PAID)->count(),
                'partial' => $purchases->where('payment_status', Purchase::PAYMENT_PARTIAL)->count(),
                'unpaid' => $purchases->where('payment_status', Purchase::PAYMENT_UNPAID)->count(),
            ],
        ];
    }

    /**
     * تقرير أرصدة وديون العملاء والموردين (شاشة 11)
     *
     * @return array<string, mixed>
     */
    public function getCustomersSuppliersReport(): array
    {
        $customers = Customer::query()
            ->where('is_default', false)
            ->orderByDesc('current_balance')
            ->get(['id', 'name_ar', 'name_en', 'phone', 'credit_limit', 'current_balance']);

        $suppliers = Supplier::query()
            ->orderByDesc('current_balance')
            ->get(['id', 'name_ar', 'name_en', 'phone', 'current_balance']);

        return [
            'total_customer_receivables' => round((float) $customers->sum('current_balance'), 2),
            'total_supplier_payables' => round((float) $suppliers->sum('current_balance'), 2),
            'customers_with_debt' => $customers->where('current_balance', '>', 0)->values(),
            'suppliers_with_balance' => $suppliers->where('current_balance', '>', 0)->values(),
        ];
    }

    /**
     * تقرير حركة المنتجات التفصيلي خلال فترة (شاشة 11)
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getProductMovementsReport(array $filters = []): array
    {
        $from = !empty($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : now()->subDays(29)->startOfDay();
        $to = !empty($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : now()->endOfDay();
        $branchId = isset($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        $movements = StockMovement::query()
            ->with(['product:id,name_ar,name_en,sku', 'user:id,name'])
            ->whereBetween('created_at', [$from, $to])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when(!empty($filters['product_id']), fn ($q) => $q->where('product_id', (int) $filters['product_id']))
            ->latest('id')
            ->limit(200)
            ->get();

        return [
            'date_range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'total_in' => round((float) $movements->where('quantity_change', '>', 0)->sum('quantity_change'), 2),
            'total_out' => round(abs((float) $movements->where('quantity_change', '<', 0)->sum('quantity_change')), 2),
            'movements_count' => $movements->count(),
            'items' => $movements,
        ];
    }

    /**
     * حساب النطاق الزمني للفترة الحالية والفترة السابقة المقارنة لها
     *
     * @param string $period today|week|month|year
     * @return array{0: Carbon, 1: Carbon, 2: Carbon, 3: Carbon}
     */
    protected function resolvePeriodRange(string $period): array
    {
        return match ($period) {
            'today' => [
                now()->startOfDay(),
                now()->endOfDay(),
                now()->subDay()->startOfDay(),
                now()->subDay()->endOfDay(),
            ],
            'month' => [
                now()->startOfMonth(),
                now()->endOfDay(),
                now()->subMonth()->startOfMonth(),
                now()->subMonth()->endOfMonth(),
            ],
            'year' => [
                now()->startOfYear(),
                now()->endOfDay(),
                now()->subYear()->startOfYear(),
                now()->subYear()->endOfYear(),
            ],
            default => [
                now()->subDays(6)->startOfDay(),
                now()->endOfDay(),
                now()->subDays(13)->startOfDay(),
                now()->subDays(7)->endOfDay(),
            ],
        };
    }

    /**
     * حساب نسبة النمو المئوية بين قيمتين مع تجنب القسمة على صفر
     *
     * @param float $current القيمة الحالية
     * @param float $previous القيمة السابقة
     * @return float نسبة النمو المئوية
     */
    protected function growthPercent(float $current, float $previous): float
    {
        if ($previous <= 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}
