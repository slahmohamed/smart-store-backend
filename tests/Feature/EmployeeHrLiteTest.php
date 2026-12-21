<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SmartStoreDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * اختبارات وحدة ملفات الموظفين والرواتب (HR Lite - EmployeeHrLiteTest)
 * تتحقق من:
 * 1. حفظ ملف الموظف الكامل مع رفع الصورة الشخصية وصورة الهوية واكتشاف انتهاء صلاحية الهوية.
 * 2. تسجيل حوافز وخصومات (فرق درج، سلفية، حافز) وحساب صافي الراتب المستحق بدقة.
 * 3. صلاحية المدير (manager) والمالك (owner) مقابل حظر الكاشير بـ 403 عن بيانات ورواتب الآخرين.
 * 4. وصول الكاشير إلى راتبه وحركاته الخاصة فقط عبر GET /api/my-salary.
 */
class EmployeeHrLiteTest extends TestCase
{
    use RefreshDatabase;

    /**
     * اختبار دورة ملف الموظف والرواتب وصلاحيات المالك والمدير والكاشير بالكامل
     */
    public function test_employee_profile_photos_salary_calculation_and_strict_rbac(): void
    {
        Storage::fake('public');
        $this->seed([RolesAndPermissionsSeeder::class, SmartStoreDemoSeeder::class]);

        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        $cashier = User::withoutStoreScope()->where('email', 'cashier@smartstore.sd')->firstOrFail();

        // إنشاء مدير فرع داخل نفس المتجر للتحقق من صلاحياته في وحدة الموظفين والرواتب
        $manager = User::withoutStoreScope()->create([
            'store_id' => $owner->store_id,
            'branch_id' => $owner->branch_id,
            'name' => 'مدير الفرع',
            'email' => 'manager@smartstore.sd',
            'phone' => '0912345678',
            'password' => Hash::make('password123'),
            'locale' => 'ar',
            'is_active' => true,
        ]);
        $manager->syncRoles(['manager']);

        // 1. المالك يحفظ ملف الموظف (الكاشير) مع رفع صورتين وهوية منتهية الصلاحية
        Sanctum::actingAs($owner);
        $profileRes = $this->post("/api/employees/{$cashier->id}/profile", [
            'full_name' => 'محمد أحمد علي عثمان',
            'gender' => 'male',
            'phone' => '+249912340001',
            'email' => 'cashier@smartstore.sd',
            'address' => 'الخرطوم - بحري',
            'age' => 27,
            'id_type' => 'national_id',
            'id_number' => 'SD-99887766',
            'id_expiry_date' => now()->subDays(10)->toDateString(),
            'base_salary' => 250000,
            'personal_photo' => UploadedFile::fake()->image('personal.jpg', 300, 300),
            'id_photo' => UploadedFile::fake()->image('national_id.jpg', 500, 320),
        ], ['Accept' => 'application/json', 'Accept-Language' => 'ar'])->assertOk();

        $profileRes
            ->assertJsonPath('data.full_name', 'محمد أحمد علي عثمان')
            ->assertJsonPath('data.is_id_expired', true)
            ->assertJsonPath('data.base_salary', 250000);

        $this->assertNotEmpty($profileRes->json('data.personal_photo_path'));
        $this->assertNotEmpty($profileRes->json('data.id_photo_path'));

        // 2. المدير يضيف حافزاً وخصمين (فرق درج + سلفية) للكاشير
        Sanctum::actingAs($manager);
        $month = '2026-12';

        $this->postJson("/api/employees/{$cashier->id}/salary-adjustments", [
            'type' => 'bonus',
            'category' => 'incentive',
            'amount' => 35000,
            'reason' => 'حافز تحقيق هدف مبيعات الأسبوع',
            'adjustment_date' => '2026-12-05',
            'month_year' => $month,
        ], ['Accept-Language' => 'ar'])->assertCreated();

        $this->postJson("/api/employees/{$cashier->id}/salary-adjustments", [
            'type' => 'deduction',
            'category' => 'cash_shortage',
            'amount' => 12000,
            'reason' => 'فرق جرد درج الكاشير نهاية الوردية المسائية',
            'adjustment_date' => '2026-12-06',
            'month_year' => $month,
        ], ['Accept-Language' => 'ar'])->assertCreated();

        $this->postJson("/api/employees/{$cashier->id}/salary-adjustments", [
            'type' => 'deduction',
            'category' => 'advance',
            'amount' => 50000,
            'reason' => 'سلفية نقدية منتصف الشهر',
            'adjustment_date' => '2026-12-07',
            'month_year' => $month,
        ], ['Accept-Language' => 'ar'])->assertCreated();

        // 3. التحقق من دقة معادلة الراتب: 250000 + 35000 - (12000 + 50000) = 223000
        $this->getJson("/api/employees/{$cashier->id}/salary-summary?month={$month}", ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('data.base_salary', 250000)
            ->assertJsonPath('data.total_bonuses', 35000)
            ->assertJsonPath('data.total_deductions', 62000)
            ->assertJsonPath('data.net_salary', 223000)
            ->assertJsonCount(3, 'data.adjustments');

        // 4. الكاشير يستطيع فقط قراءة راتبه الشخصي عبر /api/my-salary ويُمنع بـ 403 من بيانات الآخرين أو إضافة حركات
        Sanctum::actingAs($cashier);

        $this->getJson("/api/my-salary?month={$month}", ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('data.net_salary', 223000)
            ->assertJsonCount(3, 'data.adjustments');

        $this->getJson("/api/employees/{$owner->id}/profile", ['Accept-Language' => 'ar'])
            ->assertStatus(403);

        $this->getJson("/api/employees/{$owner->id}/salary-summary?month={$month}", ['Accept-Language' => 'ar'])
            ->assertStatus(403);

        $this->postJson("/api/employees/{$cashier->id}/salary-adjustments", [
            'type' => 'bonus',
            'category' => 'incentive',
            'amount' => 999999,
            'reason' => 'محاولة غير مصرح بها',
        ], ['Accept-Language' => 'ar'])->assertStatus(403);
    }
}
