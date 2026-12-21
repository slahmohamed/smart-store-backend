<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * وسيط حماية لوحة تحكم المطور العام (EnsureIsSuperAdmin)
 * يمنع وصول أي مستخدم عادي (مالك أو مدير أو كاشير) إلى مسارات /admin،
 * ويسمح فقط للمستخدم الذي يحمل الصفة is_super_admin = true.
 */
class EnsureIsSuperAdmin
{
    /**
     * التحقق من مصادقة المطور العام قبل تمرير الطلب إلى لوحة التحكم
     *
     * @param Request $request
     * @param Closure $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user === null) {
            return redirect()->route('admin.login');
        }

        if (!(bool) ($user->is_super_admin ?? false) || !$user->is_active) {
            abort(403, 'غير مصرح بالدخول — هذه اللوحة مخصصة للمطور العام (Super Admin) فقط.');
        }

        return $next($request);
    }
}
