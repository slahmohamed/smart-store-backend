<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

/**
 * مزوّد خدمات التطبيق الرئيسي (AppServiceProvider)
 * يتولى تهيئة حدود معدل الطلبات (Rate Limiting) لحماية الخادم من هجمات الإغراق والتخمين.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * تسجيل خدمات التطبيق في حاوية الخدمات
     */
    public function register(): void
    {
        //
    }

    /**
     * إقلاع خدمات التطبيق وتفعيل سياسات Rate Limiting لروابط الـ API والمصادقة والمزامنة
     */
    public function boot(): void
    {
        // إجبار استخدام بروتوكول HTTPS للروابط والنماذج والأصول في بيئة الإنتاج (مثل Wasmer Edge)
        // لمنع مشاكل Mixed Content أو فشل جلسات لوحة المطور (/admin) خلف البروكسي العكسي
        if ($this->app->isProduction() || str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // 1. الحد العام لطلبات الـ API معزول لكل متجر (store_id) حتى لا يؤثر ضغط متجر واحد على بقية المتاجر
        RateLimiter::for('api', function (Request $request): Limit {
            $user = $request->user();
            $key = $user?->store_id
                ? 'store:' . $user->store_id
                : ($user?->id ? 'user:' . $user->id : 'ip:' . $request->ip());

            return Limit::perMinute(180)->by($key)->response(function () {
                return response()->json([
                    'success' => false,
                    'message' => app()->getLocale() === 'en'
                        ? 'Too many requests for this store. Please slow down and try again shortly.'
                        : 'تم تجاوز الحد المسموح من الطلبات لهذا المتجر، يرجى الانتظار قليلاً ثم المحاولة مجدداً.',
                ], 429);
            });
        });

        // 2. حد صارم لمحاولات تسجيل الدخول والتسجيل لحماية الحسابات من التخمين (Brute Force)
        RateLimiter::for('auth', function (Request $request): Limit {
            $identifier = strtolower((string) $request->input('email', $request->input('login', 'guest')));

            return Limit::perMinute(10)->by($identifier . '|' . $request->ip())->response(function () {
                return response()->json([
                    'success' => false,
                    'message' => app()->getLocale() === 'en'
                        ? 'Too many login attempts. Please wait one minute before retrying.'
                        : 'محاولات دخول كثيرة جداً، يرجى الانتظار دقيقة واحدة قبل إعادة المحاولة.',
                ], 429);
            });
        });

        // 3. حد مخصص لعمليات المزامنة المجمّعة والتفاضلية معزول لكل متجر (store_id) لمنع عواصف الطلبات
        RateLimiter::for('sync', function (Request $request): Limit {
            $user = $request->user();
            $key = $user?->store_id
                ? 'sync:store:' . $user->store_id
                : ($user?->id ? 'sync:user:' . $user->id : 'sync:ip:' . $request->ip());

            return Limit::perMinute(60)->by($key)->response(function () {
                return response()->json([
                    'success' => false,
                    'message' => app()->getLocale() === 'en'
                        ? 'Sync rate limit exceeded for this store. Your device will retry automatically.'
                        : 'تم تجاوز معدل المزامنة المسموح لهذا المتجر، سيعيد الجهاز المحاولة تلقائياً بعد قليل.',
                ], 429);
            });
        });
    }
}
