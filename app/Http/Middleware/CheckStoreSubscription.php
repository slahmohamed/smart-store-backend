<?php

namespace App\Http\Middleware;

use App\Models\Store;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * وسيط التحقق من سريان اشتراك المتجر وحالة التفعيل (CheckStoreSubscription)
 * يُطبّق على جميع مسارات API المتجر:
 * - يستثني المطور العام (is_super_admin = true).
 * - يتحقق من حالة المتجر (active / suspended / expired) وفترة السماح (grace_period_days).
 * - عند إيقاف المتجر أو انتهاء اشتراكه وتجاوز فترة السماح، يُرجع رمز 402 Payment Required
 *   مع رسالة عربية واضحة و subscription_status لتعرض شاشة الإيقاف في Flutter دون مسح البيانات المحلية.
 */
class CheckStoreSubscription
{
    /**
     * التحقق من صلاحية اشتراك المتجر قبل السماح بمتابعة الطلب
     *
     * @param Request $request
     * @param Closure $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        if ($user === null || (bool) ($user->is_super_admin ?? false)) {
            return $next($request);
        }

        if ($user->store_id === null) {
            return $next($request);
        }

        $store = Store::query()->find((int) $user->store_id);
        if ($store === null) {
            return response()->json([
                'success' => false,
                'subscription_status' => Store::STATUS_SUSPENDED,
                'message' => app()->getLocale() === 'en'
                    ? 'Store account not found or deactivated.'
                    : 'حساب المتجر غير موجود أو تم تعطيله، يرجى التواصل مع الإدارة.',
            ], 402);
        }

        $effectiveStatus = $store->effectiveSubscriptionStatus();
        if ($effectiveStatus !== Store::STATUS_ACTIVE) {
            // تحديث الحالة في قاعدة البيانات إلى expired عند انتهاء الصلاحية وتجاوز فترة السماح
            if ($effectiveStatus === Store::STATUS_EXPIRED && $store->status === Store::STATUS_ACTIVE) {
                $store->update(['status' => Store::STATUS_EXPIRED]);
            }

            $isSuspended = $effectiveStatus === Store::STATUS_SUSPENDED;
            $reason = trim((string) ($store->suspension_reason ?? ''));

            $defaultAr = $isSuspended
                ? 'تم إيقاف اشتراك المتجر مؤقتاً — يرجى التواصل مع الإدارة لإعادة التفعيل.'
                : 'انتهى اشتراك المتجر وتجاوز فترة السماح — يرجى التواصل مع الإدارة للتجديد.';
            $defaultEn = $isSuspended
                ? 'Store subscription has been suspended. Please contact administration.'
                : 'Store subscription has expired. Please contact administration to renew.';

            return response()->json([
                'success' => false,
                'subscription_status' => $effectiveStatus,
                'suspension_reason' => $reason !== '' ? $reason : null,
                'subscription_ends_at' => $store->subscription_ends_at?->toDateString(),
                'message' => app()->getLocale() === 'en'
                    ? ($reason !== '' ? "{$defaultEn} ({$reason})" : $defaultEn)
                    : ($reason !== '' ? "{$defaultAr} (السبب: {$reason})" : $defaultAr),
            ], 402);
        }

        return $next($request);
    }
}
