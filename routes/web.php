<?php

use App\Http\Controllers\Admin\SuperAdminAuthController;
use App\Http\Controllers\Admin\SuperAdminDashboardController;
use App\Http\Middleware\AdminLocaleMiddleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * مسارات الويب ولوحة تحكم المطور العام (Super Admin Panel - /admin)
 * تدعم التبديل الفوري بين العربية (RTL) والإنجليزية (LTR)، وجميع مسارات الإدارة محمية بوسيط EnsureIsSuperAdmin.
 */
Route::get('/', function () {
    return view('welcome');
});

// مسارات تسجيل الدخول والخروج وتبديل اللغة للوحة المطور العام
Route::prefix('admin')->name('admin.')->middleware(AdminLocaleMiddleware::class)->group(function (): void {
    // تبديل لغة لوحة المطور بين العربية والإنجليزية (يعمل على شاشة الدخول وكافة صفحات اللوحة)
    Route::get('locale/{lang}', function (Request $request, string $lang) {
        $safeLang = in_array($lang, ['ar', 'en'], true) ? $lang : 'ar';
        $request->session()->put('admin_locale', $safeLang);

        return back()->withCookie(cookie('smart_store_admin_locale', $safeLang, 60 * 24 * 365));
    })->name('locale');

    Route::get('login', [SuperAdminAuthController::class, 'showLogin'])->name('login');
    Route::post('login', [SuperAdminAuthController::class, 'login'])->name('login.submit');
    Route::post('logout', [SuperAdminAuthController::class, 'logout'])->name('logout');

    // كافة صفحات لوحة التحكم العليا محمية بصلاحية is_super_admin = true
    Route::middleware('super.admin')->group(function (): void {
        Route::get('/', [SuperAdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('stores', [SuperAdminDashboardController::class, 'stores'])->name('stores');
        Route::post('stores', [SuperAdminDashboardController::class, 'createStore'])->name('stores.create');
        Route::post('stores/{store}/plan', [SuperAdminDashboardController::class, 'updateStorePlan'])->name('stores.plan');
        Route::post('stores/{store}/features', [SuperAdminDashboardController::class, 'updateStoreFeatures'])->name('stores.features');
        Route::post('stores/{store}/branches', [SuperAdminDashboardController::class, 'createStoreBranch'])->name('stores.branches.create');
        Route::post('stores/{store}/branches/{branch}/toggle', [SuperAdminDashboardController::class, 'toggleStoreBranch'])->name('stores.branches.toggle');
        Route::post('stores/{store}/extend', [SuperAdminDashboardController::class, 'extendSubscription'])->name('stores.extend');
        Route::post('stores/{store}/toggle-status', [SuperAdminDashboardController::class, 'toggleStoreStatus'])->name('stores.toggle');
        Route::post('stores/{store}/reset-owner-password', [SuperAdminDashboardController::class, 'resetStoreOwnerPassword'])->name('stores.reset-password');

        Route::post('branch-requests/{branchRequest}/approve', [SuperAdminDashboardController::class, 'approveBranchRequest'])->name('branch-requests.approve');
        Route::post('branch-requests/{branchRequest}/reject', [SuperAdminDashboardController::class, 'rejectBranchRequest'])->name('branch-requests.reject');

        // إدارة الأجهزة المربوطة وتفعيل التراخيص العتادية (Online Device Binding)
        Route::get('devices', [SuperAdminDashboardController::class, 'devices'])->name('devices');
        Route::post('devices/{authorizedDevice}/approve', [SuperAdminDashboardController::class, 'approveDevice'])->name('devices.approve');
        Route::post('devices/{authorizedDevice}/revoke', [SuperAdminDashboardController::class, 'revokeDevice'])->name('devices.revoke');
        Route::delete('devices/{authorizedDevice}', [SuperAdminDashboardController::class, 'destroyDevice'])->name('devices.destroy');

        Route::get('plans', [SuperAdminDashboardController::class, 'plans'])->name('plans');
        Route::post('plans', [SuperAdminDashboardController::class, 'createPlan'])->name('plans.create');
        Route::post('plans/{plan}', [SuperAdminDashboardController::class, 'updatePlan'])->name('plans.update');
        Route::post('app-config', [SuperAdminDashboardController::class, 'updateAppConfig'])->name('app-config.update');
        Route::post('app-config/upload-apk', [SuperAdminDashboardController::class, 'uploadApk'])->name('app-config.upload-apk');
    });
});
