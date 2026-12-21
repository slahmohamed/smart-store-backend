<?php

namespace App\Http\Middleware;

use App\Services\DeviceAuthorizationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * وسيط التحقق المستمر من صلاحية الجهاز (VerifyDeviceMiddleware)
 * يُطبّق على مسارات API المحمية للتحقق عند كل اتصال أو مزامنة من أن الجهاز
 * ما زال مفعّلاً (approved) ولم يتم إيقافه (revoked) أو فك ارتباطه من لوحة المطور.
 */
class VerifyDeviceMiddleware
{
    public function __construct(
        private readonly DeviceAuthorizationService $deviceService
    ) {
    }

    /**
     * فحص حالة الجهاز للطلب الوارد وحجب الأجهزة الموقوفة أو غير المفعّلة فوراً برمز 403
     *
     * @param Request $request
     * @param Closure(Request): Response $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || $user->is_super_admin || !$user->store_id) {
            return $next($request);
        }

        // عدم إنشاء سجل جديد في المسارات المحمية؛ فإذا تم حذف/فك ارتباط الجهاز يُعامل كموقوف فوراً
        $result = $this->deviceService->verifyForUser($user, $request, createIfMissing: false);

        if (!$result['allowed'] && $result['response'] !== null) {
            // عند إيقاف الجهاز من لوحة المطور نبطل رمز Sanctum الحالي فوراً لزيادة الأمان
            $responseData = $result['response']->getData(true);
            if (($responseData['device_status'] ?? '') === 'device_revoked') {
                $user->currentAccessToken()?->delete();
            }

            return $result['response'];
        }

        return $next($request);
    }
}
