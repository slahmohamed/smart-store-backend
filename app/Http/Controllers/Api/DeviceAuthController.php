<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuthorizedDevice;
use App\Models\User;
use App\Services\DeviceAuthorizationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم التحقق من تفعيل الجهاز (DeviceAuthController - POST /api/device/verify)
 * يتيح للتطبيق فحص حالة الجهاز (pending / approved / revoked) سواء كان المستخدم
 * مسجّل الدخول أو كان في شاشة "الجهاز بانتظار التفعيل" قبل الحصول على Token.
 */
class DeviceAuthController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly DeviceAuthorizationService $deviceService
    ) {
    }

    /**
     * فحص حالة تفعيل الجهاز عبر device_uuid و device_name (من الـ Header أو الـ Body)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function verify(Request $request): JsonResponse
    {
        $payload = $this->deviceService->extractDevicePayload($request);
        if ($payload['device_uuid'] === '') {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'The device_uuid field or X-Device-UUID header is required.'
                    : 'معرّف الجهاز الفريد (device_uuid) مطلوب للتحقق.',
                422
            );
        }

        // 1. محاولة التعرف على المستخدم سواء من جلسة Sanctum أو عبر login/email/store_id
        $user = $request->user('sanctum');
        if ($user === null && ($request->filled('login') || $request->filled('email'))) {
            $identifier = trim((string) ($request->input('login') ?? $request->input('email')));
            $user = User::withoutStoreScope()
                ->where('email', $identifier)
                ->orWhere('phone', $identifier)
                ->first();
        }

        // 2. إذا عُرف المستخدم (المرتبط بمتجر) نتحقق من جهازه أو نسجّله كـ pending
        if ($user !== null) {
            $result = $this->deviceService->verifyForUser($user, $request, createIfMissing: true);
            if (!$result['allowed'] && $result['response'] !== null) {
                return $result['response'];
            }

            return $this->successResponse([
                'device_status' => 'approved',
                'device_uuid' => $payload['device_uuid'],
                'device_name' => $result['device']?->device_name ?? $payload['device_name'],
                'approved_at' => $result['device']?->approved_at?->toIso8601String(),
            ], app()->getLocale() === 'en'
                ? 'Device is approved and active.'
                : 'الجهاز مفعّل ومصرّح له بالعمل.');
        }

        // 3. في حال عدم تمرير مستخدم (مثلاً عند ضغط "تحديث حالة التفعيل" بـ device_uuid فقط)
        $query = AuthorizedDevice::withoutStoreScope()
            ->where('device_uuid', $payload['device_uuid']);

        if ($request->filled('store_id')) {
            $query->where('store_id', (int) $request->input('store_id'));
        }

        $device = $query->latest('id')->first();
        if ($device === null) {
            return response()->json([
                'success' => false,
                'status' => 'device_pending',
                'device_status' => 'device_pending',
                'device_uuid' => $payload['device_uuid'],
                'device_name' => $payload['device_name'],
                'message' => app()->getLocale() === 'en'
                    ? 'This device is new and awaiting developer approval for activation.'
                    : 'هذا الجهاز جديد وبانتظار موافقة المطور للتفعيل',
            ], 403);
        }

        $device->forceFill(['last_seen_at' => now()])->save();

        if ($device->status === AuthorizedDevice::STATUS_PENDING) {
            return $this->deviceService->buildPendingResponse($device);
        }

        if ($device->status === AuthorizedDevice::STATUS_REVOKED) {
            return $this->deviceService->buildRevokedResponse($device->device_uuid, $device->device_name);
        }

        return $this->successResponse([
            'device_status' => 'approved',
            'device_uuid' => $device->device_uuid,
            'device_name' => $device->device_name,
            'store_id' => $device->store_id,
            'approved_at' => $device->approved_at?->toIso8601String(),
        ], app()->getLocale() === 'en'
            ? 'Device is approved and active.'
            : 'الجهاز مفعّل ومصرّح له بالعمل.');
    }
}
