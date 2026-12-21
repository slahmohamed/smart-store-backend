<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * متحكم مصادقة المطور العام (SuperAdminAuthController)
 * يدير تسجيل الدخول والخروج للوحة تحكم المطور (/admin) حصرياً لحسابات is_super_admin = true.
 */
class SuperAdminAuthController extends Controller
{
    /**
     * عرض صفحة تسجيل الدخول الخاصة بلوحة المطور
     *
     * @return View|RedirectResponse
     */
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check() && (bool) (Auth::user()?->is_super_admin ?? false)) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.login');
    }

    /**
     * التحقق من بيانات المطور العام وتسجيل جلسة الويب الآمنة
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::withoutStoreScope()
            ->where('email', strtolower(trim($credentials['email'])))
            ->where('is_super_admin', true)
            ->where('is_active', true)
            ->first();

        if ($user === null || !Hash::check($credentials['password'], (string) $user->password)) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'بيانات دخول المطور غير صحيحة أو الحساب لا يملك صلاحية Super Admin.']);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'));
    }

    /**
     * تسجيل خروج المطور العام وتنظيف الجلسة
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
