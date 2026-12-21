<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sync\BatchSyncRequest;
use App\Services\BatchSyncService;
use App\Support\StoreContext;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم المزامنة الهجينة الأوفلاين والأونلاين (SyncController)
 * يوفّر:
 * 1. POST /api/sync/batch : دفع دفعة عمليات أوفلاين (بحد أقصى 50 عملية، معاملات مستقلة، منع تكرار local_uuid).
 * 2. GET /api/sync/delta  : سحب التحديثات التفاضلية الخفيفة بتوقيت السيرفر (بحد أقصى 100 سجل/دفعة، بدون Base64).
 * 3. GET /api/sync/pull   : مسار متوافق مع النسخ السابقة يعتمد على نفس محرك المزامنة التفاضلية.
 */
class SyncController extends Controller
{
    use ApiResponse;

    /**
     * حقن خدمة المزامنة المجمّعة والتفاضلية
     */
    public function __construct(
        protected BatchSyncService $batchSyncService
    ) {}

    /**
     * استقبال ومعالجة دفعة العمليات المتراكمة أوفلاين من تطبيق Flutter (POST /api/sync/batch)
     *
     * @param BatchSyncRequest $request
     * @return JsonResponse
     */
    public function batch(BatchSyncRequest $request): JsonResponse
    {
        $report = $this->batchSyncService->processBatch($request->validated(), $request->user());

        return $this->successResponse(
            $report,
            app()->getLocale() === 'en' ? 'Batch sync completed.' : 'تمت معالجة دفعة المزامنة بنجاح.'
        );
    }

    /**
     * المزامنة التفاضلية بتوقيت السيرفر (GET /api/sync/delta?since=ISO8601&limit=100)
     * ترجع التغييرات بعد since فقط مع server_time (ISO-8601 UTC) وروابط الصور فقط.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function delta(Request $request): JsonResponse
    {
        $since = $request->query('since');
        $limit = min(BatchSyncService::DELTA_BATCH_LIMIT, max(1, (int) $request->query('limit', BatchSyncService::DELTA_BATCH_LIMIT)));
        $branchId = $request->filled('branch_id')
            ? (int) $request->query('branch_id')
            : StoreContext::getBranchId();

        $delta = $this->batchSyncService->pullDelta(
            since: is_string($since) ? $since : null,
            branchId: $branchId,
            user: $request->user(),
            limit: $limit
        );

        return $this->successResponse($delta);
    }

    /**
     * سحب التحديثات التزايدية (GET /api/sync/pull?since=ISO8601) — متوافق مع الإصدارات السابقة
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function pull(Request $request): JsonResponse
    {
        return $this->delta($request);
    }
}
