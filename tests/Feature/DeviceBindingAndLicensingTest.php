<?php

namespace Tests\Feature;

use App\Models\AuthorizedDevice;
use App\Models\Plan;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\LandlordPlansAndAdminSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SmartStoreDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * اختبار نظام الربط بالجهاز والتفعيل الأونلاين (Online Device Binding & Hardware Licensing)
 * يتحقق من دورة التفعيل الكاملة: pending (403) -> موافقة المطور مع حد max_devices والتجاوز اليدوي ->
 * دخول وتوكن مربوط ببصمة الجهاز -> VerifyDeviceMiddleware -> الإيقاف المؤقت (Revoke) وفك الارتباط (Unbind).
 */
class DeviceBindingAndLicensingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * اختبار كامل لدورة الربط بالجهاز والتفعيل والإيقاف وفك الارتباط
     */
    public function test_online_device_binding_approval_quota_revoke_and_unbind(): void
    {
        $this->seed([
            RolesAndPermissionsSeeder::class,
            LandlordPlansAndAdminSeeder::class,
            SmartStoreDemoSeeder::class,
        ]);

        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        $superAdmin = User::withoutStoreScope()->where('email', 'superadmin@smartstore.sd')->firstOrFail();
        $store = Store::query()->findOrFail($owner->store_id);

        // ضبط باقة المتجر على حد أقصى جهاز واحد فقط لاختبار حد max_devices بدقة
        $basicPlan = Plan::query()->where('slug', 'basic')->firstOrFail();
        $basicPlan->update(['max_devices' => 1]);
        $store->update(['plan_id' => $basicPlan->id]);

        $headersDevice1 = [
            'Accept-Language' => 'ar',
            'X-Device-UUID' => 'AND-HONOR-X5C-0001',
            'X-Device-Name' => 'Honor X5c',
            'X-Device-Platform' => 'android',
        ];

        // 1. محاولة تسجيل الدخول الأولى من جهاز جديد تُنشئ سجلاً بحالة pending وتُرجع 403 device_pending
        $this->postJson('/api/login', [
            'login' => $owner->email,
            'password' => 'Password@123',
        ], $headersDevice1)
            ->assertStatus(403)
            ->assertJsonPath('device_status', 'device_pending')
            ->assertJsonPath('message', 'هذا الجهاز جديد وبانتظار موافقة المطور للتفعيل');

        $device1 = AuthorizedDevice::withoutStoreScope()
            ->where('store_id', $store->id)
            ->where('device_uuid', 'AND-HONOR-X5C-0001')
            ->firstOrFail();
        $this->assertSame(AuthorizedDevice::STATUS_PENDING, $device1->status);
        $this->assertSame('Honor X5c', $device1->device_name);

        // 2. فحص POST /api/device/verify أثناء الانتظار يُرجع 403 device_pending
        $this->postJson('/api/device/verify', [
            'store_id' => $store->id,
        ], $headersDevice1)
            ->assertStatus(403)
            ->assertJsonPath('device_status', 'device_pending');

        // 3. المطور العام يفتح صفحة /admin/devices ويوافق على الجهاز الأول
        $this->actingAs($superAdmin, 'web')->get('/admin/devices')->assertOk()->assertSee('Honor X5c');
        $this->actingAs($superAdmin, 'web')
            ->post("/admin/devices/{$device1->id}/approve")
            ->assertRedirect();

        $device1->refresh();
        $this->assertSame(AuthorizedDevice::STATUS_APPROVED, $device1->status);
        $this->assertNotNull($device1->approved_at);

        // 4. بعد الموافقة: POST /api/device/verify يرجع 200 approved و POST /api/login يُصدر توكن مربوط بالبصمة
        $this->postJson('/api/device/verify', ['store_id' => $store->id], $headersDevice1)
            ->assertOk()
            ->assertJsonPath('data.device_status', 'approved');

        $loginRes = $this->postJson('/api/login', [
            'login' => $owner->email,
            'password' => 'Password@123',
        ], $headersDevice1)->assertOk();

        $token = $loginRes->json('data.token');
        $this->assertNotEmpty($token);

        // 5. المسارات المحمية (بـ VerifyDeviceMiddleware) تعمل بنجاح للجهاز المفعّل
        $this->withHeader('Authorization', "Bearer {$token}")
            ->withHeaders($headersDevice1)
            ->getJson('/api/auth/me')
            ->assertOk();

        // 6. محاولة دخول جهاز ثانٍ تُسجله كـ pending، ومحاولة تفعيله دون force_override تُرفض بسبب max_devices = 1
        $headersDevice2 = [
            'Accept-Language' => 'ar',
            'X-Device-UUID' => 'AND-SAMSUNG-A15-0002',
            'X-Device-Name' => 'Samsung A15',
            'X-Device-Platform' => 'android',
        ];
        $this->postJson('/api/login', [
            'login' => $owner->email,
            'password' => 'Password@123',
        ], $headersDevice2)
            ->assertStatus(403)
            ->assertJsonPath('device_status', 'device_pending');

        $device2 = AuthorizedDevice::withoutStoreScope()
            ->where('device_uuid', 'AND-SAMSUNG-A15-0002')
            ->firstOrFail();

        $this->actingAs($superAdmin, 'web')
            ->post("/admin/devices/{$device2->id}/approve")
            ->assertSessionHasErrors('device_quota');
        $this->assertSame(AuthorizedDevice::STATUS_PENDING, $device2->fresh()->status);

        // التجاوز اليدوي من المطور (force_override = 1) يفعّل الجهاز الثاني بنجاح
        $this->actingAs($superAdmin, 'web')
            ->post("/admin/devices/{$device2->id}/approve", ['force_override' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(AuthorizedDevice::STATUS_APPROVED, $device2->fresh()->status);

        // 7. إيقاف الجهاز الأول مؤقتاً (Revoke) يبطل التوكن ويمنع الدخول بـ 403 device_revoked
        $this->actingAs($superAdmin, 'web')
            ->post("/admin/devices/{$device1->id}/revoke")
            ->assertRedirect();
        $this->assertSame(AuthorizedDevice::STATUS_REVOKED, $device1->fresh()->status);

        $this->postJson('/api/login', [
            'login' => $owner->email,
            'password' => 'Password@123',
        ], $headersDevice1)
            ->assertStatus(403)
            ->assertJsonPath('device_status', 'device_revoked')
            ->assertJsonPath('message', 'تم إيقاف هذا الجهاز من قبل الإدارة');

        // اختبار VerifyDeviceMiddleware مباشرة على توكن حي لجهاز تم إيقافه لاحقاً أثناء المزامنة
        $login2 = $this->postJson('/api/login', [
            'login' => $owner->email,
            'password' => 'Password@123',
        ], $headersDevice2)->assertOk();
        $token2 = $login2->json('data.token');

        // إيقاف الجهاز الثاني في قاعدة البيانات دون حذف التوكن مسبقاً لمحاكاة المزامنة الفورية
        $device2->update(['status' => AuthorizedDevice::STATUS_REVOKED]);

        // تصفير جلسة الويب الخاصة بالمطور داخل الاختبار حتى يعتمد auth:sanctum على Bearer Token للجهاز الثاني
        auth()->guard('web')->logout();
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$token2}")
            ->withHeaders($headersDevice2)
            ->getJson('/api/sync/delta')
            ->assertStatus(403)
            ->assertJsonPath('device_status', 'device_revoked');

        // 8. فك الارتباط (Unbind / Delete) يحذف السجل نهائياً من قاعدة البيانات
        $this->actingAs($superAdmin, 'web')
            ->delete("/admin/devices/{$device1->id}")
            ->assertRedirect();
        $this->assertDatabaseMissing('authorized_devices', ['id' => $device1->id]);
    }
}
