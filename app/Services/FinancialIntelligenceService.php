<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\FinancialAlert;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Store;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * محرك الذكاء المالي الاستباقي (FinancialIntelligenceService)
 * يحوّل نظام "المتجر الذكي" إلى مستشار مالي يحمي رأس مال التاجر من التضخم وتآكل الأرباح عبر 4 محركات:
 * 1. محرك فصل الربح الحقيقي عن احتياطي حماية رأس المال (Dynamic Profit Splitting).
 * 2. محرك إنذار تآكل رأس المال (Capital Erosion Alert) عند ارتفاع تكلفة الشراء السوقية.
 * 3. محرك كشف هامش الربح الحرج (Margin Compression Detector) عند وصول الهامش <= 5% أو خسارة.
 * 4. محرك توزيع السيولة وإعادة الاستثمار (Liquidity Guide) لتقسيم الكاش اليومي إلى (موردين / مصروفات / كاش حر).
 * جميع الرسائل والتقارير تعتمد عملة "جنيه سوداني" ومتوافقة تماماً مع تعدد المتاجر والفروع (store_id و branch_id).
 */
class FinancialIntelligenceService
{
    /**
     * الحد الأدنى الآمن لهامش الربح (%) قبل إطلاق تنبيه هامش حرج (Margin Compression)
     */
    public const CRITICAL_MARGIN_THRESHOLD_PERCENT = 5.0;

    /**
     * المحرك (أ): فصل الربح الحقيقي القابل للصرف عن احتياطي حماية رأس المال (Dynamic Profit Splitting)
     * المعادلات المعتمدة:
     * - إجمالي المبيعات (الكاش الداخل) = مجموع صافي مبيعات البنود خلال الفترة.
     * - الربح الدفتري = مجموع (سعر البيع - التكلفة الأصلية لحظة البيع) × الكمية.
     * - احتياطي حماية رأس المال (تآكل التضخم) = مجموع max(0, تكلفة الاستبدال الحالية/لحظة البيع - التكلفة الأصلية) × الكمية المباعة.
     * - صافي الربح الحقيقي القابل للصرف = الربح الدفتري - احتياطي حماية رأس المال.
     *
     * @param int $storeId معرّف المتجر
     * @param int|null $branchId معرّف الفرع (null = كل الفروع)
     * @param Carbon $from بداية الفترة
     * @param Carbon $to نهاية الفترة
     * @return array<string, mixed>
     */
    public function calculateProfitSplitting(int $storeId, ?int $branchId, Carbon $from, Carbon $to): array
    {
        $rows = SaleItem::withoutStoreScope()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.store_id', $storeId)
            ->whereNull('sales.deleted_at')
            ->whereNull('sale_items.deleted_at')
            ->whereNotIn('sales.status', ['cancelled', 'voided'])
            ->when($branchId !== null && $branchId > 0, fn ($q) => $q->where('sales.branch_id', $branchId))
            ->whereBetween('sales.created_at', [$from, $to])
            ->select([
                'sale_items.base_quantity',
                'sale_items.quantity',
                'sale_items.line_total',
                'sale_items.tax_amount',
                'sale_items.cost_price_at_sale',
                'sale_items.cost_price',
                'sale_items.replacement_cost_at_sale',
                'sale_items.replacement_price',
                'sale_items.line_cost',
                'products.replacement_cost as current_product_replacement_cost',
            ])
            ->get();

        $totalSales = 0.0;
        $totalOriginalCost = 0.0;
        $bookProfit = 0.0;
        $capitalProtectionReserve = 0.0;

        foreach ($rows as $row) {
            $baseQty = (float) ($row->base_quantity > 0 ? $row->base_quantity : $row->quantity);
            $netRevenue = round((float) $row->line_total - (float) $row->tax_amount, 2);

            // التكلفة الأصلية للوحدة الصغرى وقت البيع
            $origUnitCost = (float) $row->cost_price_at_sale;
            if ($origUnitCost <= 0 && $baseQty > 0) {
                $origUnitCost = (float) $row->line_cost > 0
                    ? ((float) $row->line_cost / $baseQty)
                    : (float) $row->cost_price;
            }

            // تكلفة الاستبدال الأعلى بين المسجلة لحظة البيع وأحدث تكلفة استبدال في السوق لحماية رأس المال من قفزات الأسعار
            $saleReplUnitCost = (float) $row->replacement_cost_at_sale > 0
                ? (float) $row->replacement_cost_at_sale
                : (float) ($row->replacement_price ?? $origUnitCost);
            $currentMarketRepl = (float) ($row->current_product_replacement_cost ?? 0);
            $effectiveReplUnitCost = max($saleReplUnitCost, $currentMarketRepl, $origUnitCost);

            $lineOrigCost = $origUnitCost * $baseQty;
            $lineBookProfit = $netRevenue - $lineOrigCost;
            // احتياطي إعادة شراء البضاعة = الفرق بين تكلفة الاستبدال والتكلفة الأصلية × الكمية المباعة
            $lineReserve = max(0.0, ($effectiveReplUnitCost - $origUnitCost) * $baseQty);

            $totalSales += (float) $row->line_total;
            $totalOriginalCost += $lineOrigCost;
            $bookProfit += $lineBookProfit;
            $capitalProtectionReserve += $lineReserve;
        }

        // صافي الربح الحقيقي القابل للصرف = الربح الدفتري - احتياطي حماية رأس المال
        $realSpendableProfit = $bookProfit - $capitalProtectionReserve;
        $restockCapitalTotal = $totalOriginalCost + $capitalProtectionReserve;

        return [
            'currency' => 'جنيه سوداني',
            'total_sales' => round($totalSales, 2),
            'original_cost_total' => round($totalOriginalCost, 2),
            'book_profit' => round($bookProfit, 2),
            'capital_protection_reserve' => round($capitalProtectionReserve, 2),
            'restock_capital_total' => round($restockCapitalTotal, 2),
            'real_spendable_profit' => round($realSpendableProfit, 2),
            'is_erosion_warning' => $capitalProtectionReserve > 0 && $realSpendableProfit <= 0,
        ];
    }

    /**
     * المحرك (ب) و (ج): فحص منتج محدد فور تغيّر تكلفته (عند إدخال فاتورة شراء جديدة)
     * - يُنشئ تنبيه تآكل رأس المال (capital_erosion) إذا ارتفعت تكلفة الاستبدال الجديدة عن التكلفة السابقة.
     * - يُنشئ تنبيه هامش ربح حرج (margin_compression) إذا أصبح سعر البيع <= تكلفة الاستبدال أو الهامش < 5%.
     *
     * @param Product $product المنتج الذي تغيرت تكلفته
     * @param float $oldCost التكلفة السابقة للوحدة الصغرى
     * @param float $newReplacementCost تكلفة الاستبدال الجديدة للوحدة الصغرى
     * @param int|null $branchId معرّف الفرع
     * @return array<int, FinancialAlert> التنبيهات المنشأة
     */
    public function inspectProductAfterCostChange(
        Product $product,
        float $oldCost,
        float $newReplacementCost,
        ?int $branchId = null
    ): array {
        $created = [];
        $storeId = (int) $product->store_id;
        $formattedNew = number_format($newReplacementCost, 2);
        $formattedOld = number_format($oldCost, 2);
        $salePrice = (float) $product->sale_price;
        $formattedSale = number_format($salePrice, 2);

        // 1. محرك إنذار تآكل رأس المال (Capital Erosion Alert)
        if ($newReplacementCost > $oldCost) {
            $created[] = $this->upsertUnreadAlert(
                storeId: $storeId,
                branchId: $branchId,
                productId: $product->id,
                type: FinancialAlert::TYPE_CAPITAL_EROSION,
                severity: FinancialAlert::SEVERITY_WARNING,
                title: "ارتفاع تكلفة شراء: {$product->name_ar}",
                message: "تنبيه: تكلفة شراء ({$product->name_ar}) ارتفعت من {$formattedOld} إلى {$formattedNew} جنيه سوداني، يُنصح بتعديل سعر البيع لحماية رأس المال."
            );
        }

        // 2. محرك كشف هامش الربح الحرج (Margin Compression Detector)
        $marginAlert = $this->evaluateMarginCompressionForProduct($product, $branchId);
        if ($marginAlert !== null) {
            $created[] = $marginAlert;
        }

        return $created;
    }

    /**
     * المحرك (ج): فحص هامش الربح الحرج لمنتج واحد
     * إذا كان سعر البيع <= تكلفة الاستبدال الجديدة أو هامش الربح < 5% يُطلق تنبيهاً حرجاً (critical).
     *
     * @param Product $product
     * @param int|null $branchId
     * @return FinancialAlert|null
     */
    public function evaluateMarginCompressionForProduct(Product $product, ?int $branchId = null): ?FinancialAlert
    {
        $salePrice = (float) $product->sale_price;
        $replacementCost = (float) ($product->replacement_cost ?? $product->replacement_price ?? $product->cost_price);

        if ($replacementCost <= 0) {
            return null;
        }

        $marginPercent = $salePrice > 0
            ? round((($salePrice - $replacementCost) / $salePrice) * 100, 2)
            : -100.0;

        $formattedRepl = number_format($replacementCost, 2);
        $formattedSale = number_format($salePrice, 2);

        if ($salePrice <= $replacementCost) {
            return $this->upsertUnreadAlert(
                storeId: (int) $product->store_id,
                branchId: $branchId,
                productId: $product->id,
                type: FinancialAlert::TYPE_MARGIN_COMPRESSION,
                severity: FinancialAlert::SEVERITY_CRITICAL,
                title: "خطر خسارة على: {$product->name_ar}",
                message: "خطر: سعر بيع ({$product->name_ar}) البالغ {$formattedSale} جنيه سوداني لم يعد يغطي تكلفة شرائه الجديدة في السوق ({$formattedRepl} جنيه سوداني)."
            );
        }

        if ($marginPercent < self::CRITICAL_MARGIN_THRESHOLD_PERCENT) {
            return $this->upsertUnreadAlert(
                storeId: (int) $product->store_id,
                branchId: $branchId,
                productId: $product->id,
                type: FinancialAlert::TYPE_MARGIN_COMPRESSION,
                severity: FinancialAlert::SEVERITY_CRITICAL,
                title: "هامش ربح حرج ({$marginPercent}%): {$product->name_ar}",
                message: "خطر: هامش ربح ({$product->name_ar}) انخفض إلى {$marginPercent}% فقط (سعر البيع {$formattedSale} مقابل تكلفة استبدال {$formattedRepl} جنيه سوداني) — يُنصح بتعديل السعر فوراً."
            );
        }

        // إذا تم تعديل السعر وأصبح الهامش آمناً (>= 5%) نعلّم تنبيهات الهامش الحرج القديمة لهذا المنتج كمقروءة تلقائياً
        FinancialAlert::withoutStoreScope()
            ->where('store_id', $product->store_id)
            ->where('product_id', $product->id)
            ->where('type', FinancialAlert::TYPE_MARGIN_COMPRESSION)
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return null;
    }

    /**
     * فحص جماعي لكافة منتجات المتجر النشطة باستخدام chunkById لحماية الرام
     * لاكتشاف أي صنف يعاني من هامش ربح حرج (< 5%) أو بيع أقل من تكلفة الاستبدال.
     *
     * @param int $storeId
     * @param int|null $branchId
     * @return int عدد التنبيهات الحرجة المكتشفة
     */
    public function scanStoreProductsMargins(int $storeId, ?int $branchId = null): int
    {
        $detected = 0;

        Product::withoutStoreScope()
            ->where('store_id', $storeId)
            ->where('is_active', true)
            ->select(['id', 'store_id', 'name_ar', 'cost_price', 'sale_price', 'replacement_price', 'replacement_cost'])
            ->chunkById(100, function ($products) use ($branchId, &$detected): void {
                foreach ($products as $product) {
                    $alert = $this->evaluateMarginCompressionForProduct($product, $branchId);
                    if ($alert !== null) {
                        $detected++;
                    }
                }
            });

        return $detected;
    }

    /**
     * المحرك (د): حساب توزيع السيولة اليومية وإعادة الاستثمار (Liquidity Guide)
     * يقسم الكاش الداخل خلال اليوم (أو الفترة) إلى 3 خانات واضحة بالجنيه السوداني:
     * 1. مستحقات الموردين (كاش الموردين الواجب تجنيبه لسداد البضاعة).
     * 2. المصروفات التشغيلية (المصروفات اليومية + الحصة اليومية للمصروفات الشهرية الثابتة ÷ 30).
     * 3. الكاش الحر المتاح لإعادة الاستثمار والأرباح.
     *
     * @param int $storeId
     * @param int|null $branchId
     * @param Carbon $from
     * @param Carbon $to
     * @return array<string, mixed>
     */
    public function calculateLiquidityGuide(int $storeId, ?int $branchId, Carbon $from, Carbon $to): array
    {
        // إجمالي الكاش النقدي/البنكي الداخل فعلياً من المبيعات (paid_amount)
        $cashInflow = (float) Sale::withoutStoreScope()
            ->where('store_id', $storeId)
            ->whereNull('deleted_at')
            ->whereNotIn('status', ['cancelled', 'voided'])
            ->when($branchId !== null && $branchId > 0, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('created_at', [$from, $to])
            ->sum('paid_amount');

        // عدد أيام الفترة لحساب حصة المصروفات الشهرية الثابتة بدقة
        $daysCount = max(1, (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1);

        // المصروفات اليومية المسجلة خلال الفترة
        $dailyExpenses = (float) Expense::withoutStoreScope()
            ->where('store_id', $storeId)
            ->whereNull('deleted_at')
            ->when($branchId !== null && $branchId > 0, fn ($q) => $q->where('branch_id', $branchId))
            ->where(fn ($q) => $q->where('expense_type', 'daily')->orWhereNull('expense_type'))
            ->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])
            ->sum('amount');

        // الحصة اليومية من المصروفات الشهرية الثابتة (إيجار، كهرباء، رواتب ÷ 30 × عدد أيام الفترة)
        $monthlyFixedTotal = (float) Expense::withoutStoreScope()
            ->where('store_id', $storeId)
            ->whereNull('deleted_at')
            ->when($branchId !== null && $branchId > 0, fn ($q) => $q->where('branch_id', $branchId))
            ->where('expense_type', 'fixed_monthly')
            ->sum('amount');
        $fixedAllocation = round(($monthlyFixedTotal / 30) * $daysCount, 2);
        $operatingExpensesCash = round($dailyExpenses + $fixedAllocation, 2);

        // مستحقات الموردين القائمة (إجمالي أرصدة الموردين المستحقة أو حصة إعادة شراء البضاعة المباعة)
        $suppliersDebtTotal = (float) Supplier::withoutStoreScope()
            ->where('store_id', $storeId)
            ->whereNull('deleted_at')
            ->where('current_balance', '>', 0)
            ->sum('current_balance');

        // حساب تكلفة إعادة شراء البضاعة المباعة خلال الفترة لتخصيصها ضمن كاش الموردين
        $profitSplit = $this->calculateProfitSplitting($storeId, $branchId, $from, $to);
        $restockNeed = (float) $profitSplit['restock_capital_total'];

        // المبلغ الموصى بتجنيبه للموردين وإعادة التوريد (لا يتجاوز الكاش الداخل)
        $suppliersCashReserved = $cashInflow > 0
            ? round(min($cashInflow, max($restockNeed, min($suppliersDebtTotal, $cashInflow * 0.6))), 2)
            : 0.0;

        // الكاش الحر المتاح لإعادة الاستثمار والأرباح بعد خصم كاش الموردين والمصروفات التشغيلية
        $freeReinvestmentCash = round(max(0.0, $cashInflow - $suppliersCashReserved - $operatingExpensesCash), 2);
        $cashDeficit = round(max(0.0, ($suppliersCashReserved + $operatingExpensesCash) - $cashInflow), 2);

        return [
            'currency' => 'جنيه سوداني',
            'cash_inflow' => round($cashInflow, 2),
            'suppliers_cash' => $suppliersCashReserved,
            'suppliers_total_balance' => round($suppliersDebtTotal, 2),
            'operating_expenses_cash' => $operatingExpensesCash,
            'daily_expenses' => round($dailyExpenses, 2),
            'fixed_monthly_share' => $fixedAllocation,
            'free_reinvestment_cash' => $freeReinvestmentCash,
            'cash_deficit' => $cashDeficit,
        ];
    }

    /**
     * توليد وحفظ تنبيه ملخص السيولة اليومي (liquidity_summary) لمتجر محدد
     * يُستدعى عبر GenerateDailyLiquiditySummaryJob اليومي أو تلقائياً عند إغلاق وردية الكاشير.
     *
     * @param int $storeId
     * @param int|null $branchId
     * @return FinancialAlert|null
     */
    public function recordDailyLiquiditySummaryAlert(int $storeId, ?int $branchId = null): ?FinancialAlert
    {
        $from = now()->startOfDay();
        $to = now()->endOfDay();
        $guide = $this->calculateLiquidityGuide($storeId, $branchId, $from, $to);

        if ((float) $guide['cash_inflow'] <= 0 && (float) $guide['operating_expenses_cash'] <= 0) {
            return null;
        }

        $inflowFmt = number_format((float) $guide['cash_inflow'], 2);
        $supFmt = number_format((float) $guide['suppliers_cash'], 2);
        $expFmt = number_format((float) $guide['operating_expenses_cash'], 2);
        $freeFmt = number_format((float) $guide['free_reinvestment_cash'], 2);

        return $this->upsertUnreadAlert(
            storeId: $storeId,
            branchId: $branchId,
            productId: null,
            type: FinancialAlert::TYPE_LIQUIDITY_SUMMARY,
            severity: FinancialAlert::SEVERITY_INFO,
            title: 'ملخص توزيع السيولة اليومية (' . now()->toDateString() . ')',
            message: "الكاش الداخل اليوم: {$inflowFmt} جنيه سوداني — التوزيع الموصى به: كاش الموردين وإعادة التوريد ({$supFmt} جنيه سوداني) | المصروفات التشغيلية ({$expFmt} جنيه سوداني) | الكاش الحر للأرباح والتوسع ({$freeFmt} جنيه سوداني)."
        );
    }

    /**
     * تجميع لوحة المستشار المالي الذكي الشاملة (GET /api/financial-intelligence/dashboard)
     *
     * @param int $storeId
     * @param int|null $branchId
     * @param string $period today | week | month
     * @return array<string, mixed>
     */
    public function getDashboard(int $storeId, ?int $branchId, string $period = 'today'): array
    {
        [$from, $to] = $this->resolvePeriodRange($period);

        // فحص سريع للهوامش الحرجة لضمان حداثة التنبيهات قبل العرض
        $this->scanStoreProductsMargins($storeId, $branchId);

        $profitSplitting = $this->calculateProfitSplitting($storeId, $branchId, $from, $to);
        $liquidityGuide = $this->calculateLiquidityGuide($storeId, $branchId, $from, $to);

        $alerts = FinancialAlert::withoutStoreScope()
            ->with(['product:id,name_ar,name_en,sale_price,cost_price,replacement_cost,replacement_price,purchase_unit,sell_unit,conversion_factor'])
            ->where('store_id', $storeId)
            ->when($branchId !== null && $branchId > 0, fn ($q) => $q->where(fn ($sub) => $sub->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->orderBy('is_read')
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'warning' THEN 2 ELSE 3 END")
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(function (FinancialAlert $alert): array {
                $p = $alert->product;
                $repl = $p ? (float) ($p->replacement_cost ?? $p->replacement_price ?? $p->cost_price) : null;
                $suggestedSale = $repl !== null ? round($repl * 1.15, 2) : null;

                return [
                    'id' => $alert->id,
                    'type' => $alert->type,
                    'severity' => $alert->severity,
                    'title' => $alert->title,
                    'message' => $alert->message,
                    'is_read' => (bool) $alert->is_read,
                    'product_id' => $alert->product_id,
                    'product_name_ar' => $p?->name_ar,
                    'current_sale_price' => $p ? (float) $p->sale_price : null,
                    'replacement_cost' => $repl,
                    'suggested_sale_price' => $suggestedSale,
                    'created_at' => $alert->created_at?->toIso8601String(),
                ];
            })
            ->values();

        $unreadCount = $alerts->where('is_read', false)->count();
        $criticalCount = $alerts->where('is_read', false)->where('severity', FinancialAlert::SEVERITY_CRITICAL)->count();

        // مؤشرات إضافية حية من قاعدة البيانات: عدد فواتير الفترة، إجمالي الأصناف المفحوصة، وقائمة الأصناف ذات الهامش الحرج
        $invoicesCount = Sale::withoutStoreScope()
            ->where('store_id', $storeId)
            ->whereNull('deleted_at')
            ->whereNotIn('status', ['cancelled', 'voided'])
            ->when($branchId !== null && $branchId > 0, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('created_at', [$from, $to])
            ->count();

        $scannedProductsCount = Product::withoutStoreScope()
            ->where('store_id', $storeId)
            ->where('is_active', true)
            ->count();

        $atRiskProducts = Product::withoutStoreScope()
            ->where('store_id', $storeId)
            ->where('is_active', true)
            ->select(['id', 'name_ar', 'sale_price', 'cost_price', 'replacement_cost', 'replacement_price'])
            ->get()
            ->map(function (Product $p): ?array {
                $sale = (float) $p->sale_price;
                $repl = (float) ($p->replacement_cost ?? $p->replacement_price ?? $p->cost_price);
                if ($repl <= 0) {
                    return null;
                }
                $marginPct = $sale > 0 ? round((($sale - $repl) / $sale) * 100, 2) : -100.0;
                if ($sale <= $repl || $marginPct < self::CRITICAL_MARGIN_THRESHOLD_PERCENT) {
                    return [
                        'id' => $p->id,
                        'name_ar' => $p->name_ar,
                        'sale_price' => round($sale, 2),
                        'replacement_cost' => round($repl, 2),
                        'margin_percent' => $marginPct,
                        'suggested_sale_price' => round($repl * 1.15, 2),
                    ];
                }
                return null;
            })
            ->filter()
            ->sortBy('margin_percent')
            ->take(10)
            ->values();

        return [
            'period' => $period,
            'currency' => 'جنيه سوداني',
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'branch_id' => $branchId,
            'server_time' => now()->toIso8601String(),
            'invoices_count' => $invoicesCount,
            'scanned_products_count' => $scannedProductsCount,
            'at_risk_products_count' => $atRiskProducts->count(),
            'at_risk_products' => $atRiskProducts,
            'profit_splitting' => $profitSplitting,
            'liquidity_guide' => $liquidityGuide,
            'unread_alerts_count' => $unreadCount,
            'critical_alerts_count' => $criticalCount,
            'alerts' => $alerts,
        ];
    }

    /**
     * تحديث أو إنشاء تنبيه غير مقروء بدون تكرار مزعج لنفس المنتج ونفس نوع التنبيه
     */
    private function upsertUnreadAlert(
        int $storeId,
        ?int $branchId,
        ?int $productId,
        string $type,
        string $severity,
        string $title,
        string $message
    ): FinancialAlert {
        $query = FinancialAlert::withoutStoreScope()
            ->where('store_id', $storeId)
            ->where('type', $type)
            ->where('is_read', false);

        if ($productId !== null) {
            $query->where('product_id', $productId);
        } else {
            $query->whereNull('product_id')->whereDate('created_at', now()->toDateString());
        }

        $existing = $query->first();
        if ($existing !== null) {
            $existing->update([
                'branch_id' => $branchId ?? $existing->branch_id,
                'severity' => $severity,
                'title' => $title,
                'message' => $message,
            ]);
            return $existing;
        }

        return FinancialAlert::withoutStoreScope()->create([
            'store_id' => $storeId,
            'branch_id' => $branchId,
            'product_id' => $productId,
            'type' => $type,
            'severity' => $severity,
            'title' => $title,
            'message' => $message,
            'is_read' => false,
        ]);
    }

    /**
     * تحويل رمز الفترة الزمنية إلى نطاق تاريخي (بداية ونهاية)
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolvePeriodRange(string $period): array
    {
        return match ($period) {
            'week' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
            'month' => [now()->startOfMonth(), now()->endOfDay()],
            default => [now()->startOfDay(), now()->endOfDay()],
        };
    }

    /**
     * تشغيل الفحص اليومي للسيولة والهوامش لجميع المتاجر النشطة (للمهمة المجدولة اليومية)
     *
     * @return int عدد المتاجر التي تمت معالجتها
     */
    public function runDailyIntelligenceForAllActiveStores(): int
    {
        $processed = 0;

        Store::query()
            ->where('is_active', true)
            ->select(['id'])
            ->chunkById(50, function ($stores) use (&$processed): void {
                foreach ($stores as $store) {
                    $this->scanStoreProductsMargins((int) $store->id, null);
                    $this->recordDailyLiquiditySummaryAlert((int) $store->id, null);
                    $processed++;
                }
            });

        return $processed;
    }
}
