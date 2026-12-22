<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\LandlordPlansAndAdminSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SmartStoreDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * اختبارات طبقة المطور العام وحماية الاشتراكات وحصص الباقات (SuperAdminAndLandlordTest)
 * تتحقق من:
 * 1. مسار GET /api/app-config العام وإرجاع min_app_version.
 * 2. وسيط CheckStoreSubscription: إرجاع 402 Payment Required عند الإيقاف أو انتهاء الاشتراك بعد فترة السماح.
 * 3. خدمة PlanQuotaService: منع تجاوز حد الفروع/المستخدمين/المنتجات للباقة الأساسية.
 * 4. حماية لوحة /admin بـ EnsureIsSuperAdmin (منع المستخدم العادي 403 والسماح للمطور بإنشاء متجر وإيقافه وتحديث الإصدار).
 */
class SuperAdminAndLandlordTest extends TestCase
{
    use RefreshDatabase;

    /**
     * اختبار حماية الاشتراك 402 وحدود الباقات وإعدادات التطبيق ولوحة المطور العام /admin
     */
    public function test_subscription_402_quotas_app_config_and_super_admin_panel(): void
    {
        $this->seed([
            RolesAndPermissionsSeeder::class,
            LandlordPlansAndAdminSeeder::class,
            SmartStoreDemoSeeder::class,
        ]);

        // 1. فحص مسار التحديث الإجباري العام GET /api/app-config
        $this->getJson('/api/app-config')
            ->assertOk()
            ->assertJsonPath('data.min_app_version', '1.0.0');

        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        $store = Store::query()->findOrFail($owner->store_id);
        $basicPlan = Plan::query()->where('slug', 'basic')->firstOrFail();

        // 2. اختبار PlanQuotaService + CheckStoreFeature: على الباقة الأساسية (multi_branch = false) تُحظر أولاً بـ 403
        $store->update([
            'plan_id' => $basicPlan->id,
            'status' => Store::STATUS_ACTIVE,
            'is_active' => true,
            'subscription_ends_at' => now()->addDays(30)->toDateString(),
            'feature_overrides' => null,
        ]);

        Sanctum::actingAs($owner);
        $this->postJson('/api/branches', [
            'name_ar' => 'فرع غير مفعل',
        ], ['Accept-Language' => 'ar'])
            ->assertStatus(403)
            ->assertJsonPath('disabled_feature', 'multi_branch');

        // عند تفعيل multi_branch لهذا المتجر: المالك يُمنع من إنشاء فرع مباشر (حصراً للمطور العام)، وخدمة PlanQuotaService تفرض الحد الأقصى
        $store->update(['feature_overrides' => ['multi_branch' => true]]);
        $this->postJson('/api/branches', [
            'name_ar' => 'فرع مباشر ممنوع',
        ], ['Accept-Language' => 'ar'])
            ->assertStatus(403)
            ->assertJsonPath('platform_managed_branches', true);

        // التحقق من عمل خدمة الحصص PlanQuotaService مباشرة على حد الفروع (max_branches = 1)
        $quotaExceptionThrown = false;
        try {
            app(\App\Services\PlanQuotaService::class)->assertCanCreateBranch($store->id);
        } catch (\DomainException $e) {
            $quotaExceptionThrown = str_contains($e->getMessage(), 'الحد الأقصى المسموح به لعدد الفروع');
        }
        $this->assertTrue($quotaExceptionThrown);
        $store->update(['feature_overrides' => null]);

        // 3. اختبار الإيقاف الفوري (Kill Switch) -> يُرجع 402 Payment Required مع subscription_status = suspended
        $store->update([
            'status' => Store::STATUS_SUSPENDED,
            'is_active' => false,
            'suspension_reason' => 'تأخر سداد الاشتراك',
        ]);

        $this->getJson('/api/dashboard', ['Accept-Language' => 'ar'])
            ->assertStatus(402)
            ->assertJsonPath('subscription_status', 'suspended');

        // 4. اختبار انتهاء الاشتراك وتجاوز فترة السماح -> يُرجع 402 مع subscription_status = expired
        $store->update([
            'status' => Store::STATUS_ACTIVE,
            'is_active' => true,
            'subscription_ends_at' => now()->subDays(10)->toDateString(),
            'grace_period_days' => 3,
            'suspension_reason' => null,
        ]);

        $this->getJson('/api/dashboard', ['Accept-Language' => 'ar'])
            ->assertStatus(402)
            ->assertJsonPath('subscription_status', 'expired');

        // مسار تسجيل الخروج يظل يعمل حتى عند انتهاء الاشتراك
        $this->postJson('/api/auth/logout')->assertOk();

        // إعادة تفعيل المتجر لاختبار لوحة المطور (مع refresh لتحديث status بعد تغيّرها إلى expired في DB)
        $store->refresh();
        $store->update([
            'status' => Store::STATUS_ACTIVE,
            'is_active' => true,
            'subscription_ends_at' => now()->addDays(60)->toDateString(),
        ]);

        // 5. اختبار لوحة تحكم المطور /admin: الضيف يُحوّل لـ /admin/login والمالك العادي يُرفض بـ 403
        app('auth')->forgetGuards();
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->actingAs($owner, 'web')->get('/admin')->assertStatus(403);

        // 6. اختبار تسجيل الدخول الفعلي عبر جلسة الويب (/admin/login -> /admin) لمنع أي استدعاء متكرر في BelongsToStore
        app('auth')->forgetGuards();
        $this->post('/admin/login', [
            'email' => 'superadmin@smartstore.sd',
            'password' => 'SuperAdmin@123',
        ])->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
        $this->get('/admin/stores')->assertOk();
        $this->get('/admin/plans')->assertOk();

        // 7. دخول المطور العام وإجراء عمليات الإنشاء والإيقاف وتحديث min_app_version
        $superAdmin = User::withoutStoreScope()->where('email', 'superadmin@smartstore.sd')->firstOrFail();
        $this->actingAs($superAdmin, 'web')->get('/admin')->assertOk();
        $this->actingAs($superAdmin, 'web')->get('/admin/stores')->assertOk();
        $this->actingAs($superAdmin, 'web')->get('/admin/plans')->assertOk();

        // إنشاء متجر جديد من لوحة المطور مع المالك والفرع الرئيسي تلقائياً
        $this->actingAs($superAdmin, 'web')->post('/admin/stores', [
            'store_name_ar' => 'سوبرماركت النيل الجديد',
            'owner_name' => 'أحمد النيل',
            'owner_email' => 'ahmed@nilestore.sd',
            'owner_phone' => '0911122233',
            'owner_password' => 'Secret@123',
            'plan_id' => $basicPlan->id,
            'subscription_days' => 30,
            'grace_period_days' => 3,
        ])->assertRedirect('/admin/stores');

        $this->assertTrue(Store::query()->where('email', 'ahmed@nilestore.sd')->exists());
        $this->assertTrue(User::withoutStoreScope()->where('email', 'ahmed@nilestore.sd')->exists());

        // تحديث min_app_version من لوحة المطور والتحقق منه عبر GET /api/app-config
        $this->actingAs($superAdmin, 'web')->post('/admin/app-config', [
            'min_app_version' => '1.2.0',
            'latest_app_version' => '1.2.5',
            'update_message_ar' => 'يرجى التحديث للإصدار 1.2.0',
        ])->assertRedirect();

        $this->getJson('/api/app-config')
            ->assertOk()
            ->assertJsonPath('data.min_app_version', '1.2.0')
            ->assertJsonPath('data.latest_app_version', '1.2.5');

        // 8. اختبار التحكم الفردي بميزات المتجر (Feature Flags + CheckStoreFeature):
        // المتجر على الباقة الأساسية (stocktake = false) -> محاولة فتح الجرد تُرفض بـ 403 disabled_feature
        Sanctum::actingAs($owner);
        $this->getJson('/api/stocktakes', ['Accept-Language' => 'ar'])
            ->assertStatus(403)
            ->assertJsonPath('disabled_feature', 'stocktake');

        // المطور العام يفعّل "جرد المخزون" لهذا المتجر وحده من لوحة /admin -> يعمل الجرد فوراً (200)
        $this->actingAs($superAdmin, 'web')->post("/admin/stores/{$store->id}/features", [
            'override_stocktake' => 'on',
            'override_multi_branch' => 'inherit',
            'override_hr_salaries' => 'off',
            'override_bulk_price_update' => 'inherit',
            'override_capital_intelligence' => 'inherit',
            'override_offers_discounts' => 'inherit',
        ])->assertRedirect();

        Sanctum::actingAs($owner);
        $this->getJson('/api/stocktakes')->assertOk();
        $this->getJson('/api/employees')
            ->assertStatus(403)
            ->assertJsonPath('disabled_feature', 'hr_salaries');

        // إنشاء باقة مخصصة جديدة من لوحة المطور
        $this->actingAs($superAdmin, 'web')->post('/admin/plans', [
            'name' => 'باقة الصيدليات الخاصة',
            'monthly_price' => 95000,
            'max_branches' => 2,
            'max_users' => 6,
            'max_products' => 3000,
            'feature_stocktake' => '1',
        ])->assertRedirect('/admin/plans');
        $this->assertTrue(Plan::query()->where('name', 'باقة الصيدليات الخاصة')->exists());

        // 9. اختبار رفع ملف APK جديد من لوحة المطور ونشر إشعار التحديث والتحميل عبر GET /api/app-download:
        Storage::fake('public');
        $fakeApk = UploadedFile::fake()->create('smart-store-v1.3.0.apk', 200, 'application/vnd.android.package-archive');

        $this->actingAs($superAdmin, 'web')->post('/admin/app-config/upload-apk', [
            'apk_file' => $fakeApk,
            'release_version' => '1.3.0',
            'is_mandatory' => '0',
            'update_message_ar' => 'إصدار جديد يتضمن تحسينات المبيعات.',
        ])->assertRedirect('/admin/plans');

        Storage::disk('public')->assertExists('releases/smart-store-v1.3.0.apk');

        $this->getJson('/api/app-config')
            ->assertOk()
            ->assertJsonPath('data.latest_app_version', '1.3.0')
            ->assertJsonPath('data.apk_file_name', 'smart-store-v1.3.0.apk')
            ->assertJsonPath('data.update_message_ar', 'إصدار جديد يتضمن تحسينات المبيعات.');

        $downloadResponse = $this->get('/api/app-download');
        $downloadResponse->assertOk();

        // 10. اختبار طلب استعادة كلمة المرور الحقيقي + إعادة تعيين كلمة مرور المالك من لوحة المطور
        $this->postJson('/api/auth/forgot-password', [
            'login' => $owner->email,
        ])->assertOk()->assertJsonPath('success', true);

        $this->actingAs($superAdmin, 'web')->post("/admin/stores/{$store->id}/reset-owner-password", [
            'new_password' => 'NewSecret@2026',
        ])->assertRedirect();

        $this->postJson('/api/auth/login', [
            'login' => $owner->email,
            'password' => 'NewSecret@2026',
            'device_name' => 'ResetVerifyDevice',
        ])->assertOk();

        // 11. اختبار تبديل اللغة (عربي RTL / إنجليزي LTR) في شاشة الدخول وصفحات لوحة المطور العام
        auth()->guard('web')->logout();
        app('auth')->forgetGuards();
        $this->get('/admin/locale/en')->assertRedirect();
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('dir="ltr"', false)
            ->assertSee('Super Admin Control Panel');

        $this->actingAs($superAdmin, 'web')->get('/admin')
            ->assertOk()
            ->assertSee('dir="ltr"', false)
            ->assertSee('Command Center &amp; Analytics', false);

        $this->actingAs($superAdmin, 'web')->get('/admin/stores')
            ->assertOk()
            ->assertSee('Stores &amp; Subscriptions', false);

        $this->actingAs($superAdmin, 'web')->get('/admin/devices')
            ->assertOk()
            ->assertSee('Authorized Devices &amp; Hardware Licensing', false);

        $this->actingAs($superAdmin, 'web')->get('/admin/plans')
            ->assertOk()
            ->assertSee('Plans &amp; App Releases', false);

        // العودة إلى اللغة العربية (RTL) والتحقق من عودة الاتجاه والنصوص العربية
        $this->get('/admin/locale/ar')->assertRedirect();
        auth()->guard('web')->logout();
        app('auth')->forgetGuards();
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('لوحة تحكم المطور العام');
    }
}
