<?php

namespace App\Jobs;

use App\Services\FinancialIntelligenceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * مهمة مجدولة يومية لتوليد ملخص السيولة وفحص الهوامش الحرجة (GenerateDailyLiquiditySummaryJob)
 * - عند تشغيلها بدون storeId: تمر على كافة المتاجر النشطة يومياً وتولّد ملخص توزيع السيولة.
 * - عند استدعائها مع storeId/branchId (مثلاً عند إغلاق وردية الكاشير): تحسب وتُصدر ملخص السيولة الفوري لذلك المتجر والفرع.
 */
class GenerateDailyLiquiditySummaryJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * تهيئة المهمة بمعرّف المتجر والفرع الاختياريين
     */
    public function __construct(
        public ?int $storeId = null,
        public ?int $branchId = null
    ) {}

    /**
     * تنفيذ منطق محرك السيولة وإعادة الاستثمار وفحص الهوامش
     */
    public function handle(FinancialIntelligenceService $intelligenceService): void
    {
        if ($this->storeId !== null && $this->storeId > 0) {
            $intelligenceService->scanStoreProductsMargins($this->storeId, $this->branchId);
            $intelligenceService->recordDailyLiquiditySummaryAlert($this->storeId, $this->branchId);
            return;
        }

        $intelligenceService->runDailyIntelligenceForAllActiveStores();
    }
}
