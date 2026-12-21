<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FinancialAlert;
use App\Services\FinancialIntelligenceService;
use App\Support\StoreContext;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم منظومة الذكاء المالي الاستباقي (FinancialIntelligenceController)
 * متاح للمالك (owner) والمدير (manager) والمحاسب (accountant) للقراءة، وممنوع تماماً عن الكاشير (403 Forbidden).
 * - GET /api/financial-intelligence/dashboard: يعرض أرقام المحركات الأربعة والتنبيهات الاستباقية بالجنيه السوداني.
 * - PATCH /api/financial-intelligence/alerts/{alert}/read: تعليم تنبيه محدد كمقروء.
 * - POST /api/financial-intelligence/scan: تشغيل فحص فوري لكافة الأصناف وتوليد ملخص السيولة.
 */
class FinancialIntelligenceController extends Controller
{
    use ApiResponse;

    /**
     * حقن خدمة محرك الذكاء المالي الاستباقي
     */
    public function __construct(
        protected FinancialIntelligenceService $intelligenceService
    ) {}

    /**
     * استعراض لوحة المستشار المالي الذكي (حماية رأس المال، توزيع السيولة، والتنبيهات الاستباقية)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user === null || $user->isCashierOnly()) {
            return $this->errorResponse(
                'غير مصرح للكاشير بالوصول إلى لوحة المستشار المالي الذكي.',
                403
            );
        }

        $period = (string) $request->query('period', 'today');
        if (!in_array($period, ['today', 'week', 'month'], true)) {
            $period = 'today';
        }

        $branchId = StoreContext::getBranchId();
        $data = $this->intelligenceService->getDashboard((int) $user->store_id, $branchId, $period);

        return $this->successResponse($data);
    }

    /**
     * تعليم تنبيه مالي كمقروء (PATCH /api/financial-intelligence/alerts/{alert}/read)
     *
     * @param Request $request
     * @param int $alertId
     * @return JsonResponse
     */
    public function markAlertRead(Request $request, int $alertId): JsonResponse
    {
        $user = $request->user();
        if ($user === null || $user->isCashierOnly()) {
            return $this->errorResponse(
                'غير مصرح للكاشير بتعديل حالة التنبيهات المالية.',
                403
            );
        }

        $alert = FinancialAlert::query()->findOrFail($alertId);
        $alert->update(['is_read' => true]);

        return $this->successResponse([
            'id' => $alert->id,
            'is_read' => true,
        ], 'تم تعليم التنبيه كمقروء بنجاح.');
    }

    /**
     * تشغيل فحص استباقي فوري لهوامش المنتجات وتوليد ملخص السيولة اليومي
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function runScan(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user === null || !$user->hasAnyRole(['owner', 'manager'])) {
            return $this->errorResponse(
                'تشغيل الفحص المالي متاح للمالك والمدير فقط.',
                403
            );
        }

        $branchId = StoreContext::getBranchId();
        $detected = $this->intelligenceService->scanStoreProductsMargins((int) $user->store_id, $branchId);
        $this->intelligenceService->recordDailyLiquiditySummaryAlert((int) $user->store_id, $branchId);

        return $this->successResponse([
            'critical_margins_detected' => $detected,
        ], "تم إكمال الفحص الاستباقي بنجاح (تم رصد {$detected} تنبيه هامش حرج).");
    }
}
