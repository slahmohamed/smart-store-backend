<?php

use App\Http\Middleware\CheckStoreFeature;
use App\Http\Middleware\CheckStoreSubscription;
use App\Http\Middleware\EnsureIsSuperAdmin;
use App\Http\Middleware\LocaleMiddleware;
use App\Http\Middleware\StoreContextMiddleware;
use App\Http\Middleware\VerifyDeviceMiddleware;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * ملف تهيئة تطبيق Laravel 12 (bootstrap/app.php)
 * يفعّل مسارات API، ويربط وسيط اللغة (LocaleMiddleware) وحدود الطلبات (Rate Limiting)
 * ووسيط عزل المتاجر (StoreContextMiddleware) وصلاحيات Spatie ومعالجة أخطاء JSON الموحدة.
 */
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // الوثوق بترويسات البروكسي العكسي (Cloudflare Tunnel / Nginx / Load Balancer) لدعم HTTPS وروابط الصور ولوحة /admin بشكل سليم
        $middleware->trustProxies(at: '*');

        // تطبيق وسيط ضبط اللغة (Accept-Language) وحدود الطلبات (throttle:api) على كافة مسارات API تلقائياً
        $middleware->prependToGroup('api', [
            LocaleMiddleware::class,
        ]);

        $middleware->throttleApi('api');

        // تسجيل الأسماء المختصرة للوسائط لاستخدامها داخل ملف routes/api.php و routes/web.php
        $middleware->alias([
            'locale' => LocaleMiddleware::class,
            'store.context' => StoreContextMiddleware::class,
            'store.subscription' => CheckStoreSubscription::class,
            'store.feature' => CheckStoreFeature::class,
            'device.verified' => VerifyDeviceMiddleware::class,
            'super.admin' => EnsureIsSuperAdmin::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // ضمان إرجاع كافة أخطاء مسارات API بصيغة JSON مترجمة حسب اللغة النشطة
        $exceptions->shouldRenderJsonWhen(function (Request $request): bool {
            return $request->is('api/*') || $request->expectsJson();
        });

        // معالجة أخطاء المنطق التجاري (مثل: نفاد المخزون، تجاوز سقف الائتمان، إغلاق وردية غير مفتوحة)
        $exceptions->render(function (DomainException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }
        });

        // معالجة أخطاء التحقق من المدخلات (FormRequest Validation)
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => app()->getLocale() === 'en'
                        ? 'The provided data is invalid.'
                        : 'البيانات المدخلة غير صالحة، يرجى مراجعة الحقول.',
                    'errors' => $e->errors(),
                ], 422);
            }
        });

        // معالجة أخطاء عدم المصادقة (Sanctum)
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => app()->getLocale() === 'en'
                        ? 'Unauthenticated. Please log in.'
                        : 'غير مصرح بالدخول، يرجى تسجيل الدخول أولاً.',
                ], 401);
            }
        });

        // معالجة أخطاء نقص الصلاحيات (Spatie Permission / Authorization)
        $exceptions->render(function (UnauthorizedException|AuthorizationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => app()->getLocale() === 'en'
                        ? 'You do not have permission to perform this action.'
                        : 'ليس لديك الصلاحية الكافية لتنفيذ هذا الإجراء.',
                ], 403);
            }
        });

        // معالجة أخطاء عدم العثور على السجل (404)
        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => app()->getLocale() === 'en'
                        ? 'The requested resource was not found.'
                        : 'العنصر المطلوب غير موجود أو لا يتبع لمتجرك.',
                ], 404);
            }
        });
    })->create();
