<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * وسيط ضبط اللغة التلقائي (LocaleMiddleware)
 * يقرأ ترويسة Accept-Language من الطلب القادم من تطبيق Flutter (أو لغة المستخدم/المتجر كبديل)،
 * ويضبط لغة Laravel و Carbon (ar أو en) مع إضافة ترويسة Content-Language في الاستجابة.
 */
class LocaleMiddleware
{
    /**
     * اللغات المدعومة رسمياً في تطبيق "المتجر الذكي"
     *
     * @var list<string>
     */
    protected const SUPPORTED_LOCALES = ['ar', 'en'];

    /**
     * معالجة الطلب الوارد وضبط اللغة المناسبة قبل تمريره للمتحكمات
     *
     * @param Request $request الطلب الوارد
     * @param Closure $next الطبقة التالية في سلسلة الوسائط
     * @return Response الاستجابة النهائية مرفقاً بها ترويسة اللغة
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolveLocale($request);

        // ضبط لغة إطار العمل وتواريخ Carbon حسب اللغة المحددة
        app()->setLocale($locale);
        Carbon::setLocale($locale);

        /** @var Response $response */
        $response = $next($request);

        // إرجاع اللغة المطبّقة فعلياً في ترويسة الاستجابة لوضوح التكامل مع Flutter
        $response->headers->set('Content-Language', $locale);

        return $response;
    }

    /**
     * تحديد اللغة المطلوبة وفق ترتيب الأولوية:
     * 1. ترويسة Accept-Language (مثل: ar, ar-SD, en, en-US)
     * 2. لغة المستخدم المسجّل حالياً (إن وُجد)
     * 3. اللغة الافتراضية للنظام (العربية ar)
     *
     * @param Request $request الطلب الوارد
     * @return string رمز اللغة المعتمد (ar أو en)
     */
    protected function resolveLocale(Request $request): string
    {
        $header = $request->header('Accept-Language');

        if (!empty($header)) {
            // استخراج أول رمز لغة من الترويسة (مثلاً en-US,en;q=0.9 -> en)
            $primary = strtolower(substr(trim(explode(',', $header)[0]), 0, 2));

            if (in_array($primary, self::SUPPORTED_LOCALES, true)) {
                return $primary;
            }
        }

        // في حال عدم إرسال الهيدر، نعتمد لغة المستخدم المسجل إن وجدت
        if (Auth::hasUser()) {
            $userLocale = strtolower((string) (Auth::user()?->locale ?? ''));
            if (in_array($userLocale, self::SUPPORTED_LOCALES, true)) {
                return $userLocale;
            }
        }

        return 'ar';
    }
}
