<?php

namespace App\Http\Middleware;

use App\Models\Store;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * وسيط التحقق من تفعيل ميزة معينة لاشتراك المتجر (CheckStoreFeature)
 * يقرأ الحالة النهائية للميزة من (باقة المتجر + التخصيص الفردي feature_overrides للمطور):
 * - يستثني المطور العام (is_super_admin = true).
 * - إذا كانت الميزة مطفأة، يُرجع رمز 403 Forbidden مع disabled_feature ورسالة عربية واضحة.
 */
class CheckStoreFeature
{
    /**
     * التحقق من تفعيل الميزة المطلوبة قبل السماح بالوصول للمسار
     *
     * @param Request $request
     * @param Closure $next
     * @param string $featureKey مفتاح الميزة (مثل stocktake أو multi_branch أو hr_salaries)
     * @return Response
     */
    public function handle(Request $request, Closure $next, string $featureKey): Response
    {
        $user = Auth::user();
        if ($user === null || (bool) ($user->is_super_admin ?? false) || $user->store_id === null) {
            return $next($request);
        }

        $store = Store::query()->with('plan')->find((int) $user->store_id);
        if ($store === null) {
            return $next($request);
        }

        if (!$store->hasFeature($featureKey)) {
            return response()->json([
                'success' => false,
                'disabled_feature' => $featureKey,
                'message' => app()->getLocale() === 'en'
                    ? 'This feature is not enabled in your current subscription. Please contact administration to activate it.'
                    : 'هذه الميزة غير مفعّلة في اشتراكك الحالي — تواصل مع الإدارة لتفعيلها.',
            ], 403);
        }

        return $next($request);
    }
}
