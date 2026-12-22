<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * وسيط ضبط لغة لوحة تحكم المطور العام (AdminLocaleMiddleware)
 * يقرأ اللغة المختارة (ar أو en) من الجلسة أو الكوكي ويضبط اتجاه الواجهة (RTL / LTR) تلقائياً
 * على كافة صفحات /admin بما فيها صفحة تسجيل الدخول.
 */
class AdminLocaleMiddleware
{
    /**
     * معالجة الطلب وتطبيق لغة الواجهة المختارة للوحة المطور
     *
     * @param Request $request
     * @param Closure(Request): Response $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = (string) ($request->session()->get('admin_locale') ?: $request->cookie('smart_store_admin_locale', 'ar'));
        if (!in_array($locale, ['ar', 'en'], true)) {
            $locale = 'ar';
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
