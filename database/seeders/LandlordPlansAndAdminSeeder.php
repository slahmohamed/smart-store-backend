<?php

namespace Database\Seeders;

use App\Models\AppConfig;
use App\Models\Plan;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * بذر الباقات الافتراضية الثلاث وحساب المطور الرئيسي وإعدادات إصدار التطبيق (LandlordPlansAndAdminSeeder)
 * - يُنشئ 3 باقات قياسية:
 *   1. الباقة الأساسية (دكان / بداية) — 1 فرع، 3 مستخدمين، 500 منتج
 *   2. الباقة الاحترافية (سوبرماركت - الأكثر طلباً) — 3 فروع، 15 مستخدماً، 5000 منتج
 *   3. باقة الأعمال (سلاسل ومؤسسات) — 20 فرعاً، 100 مستخدم، 100000 منتج (جميع الميزات مفتوحة)
 * - يربط المتاجر القائمة التي بدون باقة بباقة الأعمال مع اشتراك نشط لمدة سنة.
 * - يُنشئ حساب المطور العام (superadmin@smartstore.sd / SuperAdmin@123) بصلاحية is_super_admin = true.
 */
class LandlordPlansAndAdminSeeder extends Seeder
{
    /**
     * تنفيذ البذر بأمان ودون تكرار (Idempotent)
     */
    public function run(): void
    {
        // 1. الباقة الأساسية (دكان / بداية)
        Plan::query()->updateOrCreate(
            ['slug' => 'basic'],
            [
                'name' => 'الباقة الأساسية (دكان)',
                'max_branches' => 1,
                'max_users' => 3,
                'max_products' => 500,
                'max_devices' => 2,
                'monthly_price' => 50000.00,
                'is_active' => true,
                'features' => [
                    'multi_branch' => false,
                    'stocktake' => false,
                    'hr_salaries' => false,
                    'bulk_price_update' => false,
                    'capital_intelligence' => false,
                    'offers_discounts' => true,
                ],
            ]
        );

        // 2. الباقة الاحترافية (سوبرماركت - الأكثر طلباً)
        Plan::query()->updateOrCreate(
            ['slug' => 'pro'],
            [
                'name' => 'الباقة الاحترافية (سوبرماركت)',
                'max_branches' => 3,
                'max_users' => 15,
                'max_products' => 5000,
                'max_devices' => 5,
                'monthly_price' => 120000.00,
                'is_active' => true,
                'features' => [
                    'multi_branch' => true,
                    'stocktake' => true,
                    'hr_salaries' => true,
                    'bulk_price_update' => true,
                    'capital_intelligence' => true,
                    'offers_discounts' => true,
                ],
            ]
        );

        // 3. باقة الأعمال (سلاسل ومؤسسات - كافة الميزات مفتوحة)
        $enterprisePlan = Plan::query()->updateOrCreate(
            ['slug' => 'enterprise'],
            [
                'name' => 'باقة الأعمال (سلاسل ومؤسسات)',
                'max_branches' => 20,
                'max_users' => 100,
                'max_products' => 100000,
                'max_devices' => 25,
                'monthly_price' => 250000.00,
                'is_active' => true,
                'features' => [
                    'multi_branch' => true,
                    'stocktake' => true,
                    'hr_salaries' => true,
                    'bulk_price_update' => true,
                    'capital_intelligence' => true,
                    'offers_discounts' => true,
                ],
            ]
        );

        // ربط المتاجر الحالية التي لا تملك باقة بعد بباقة الأعمال مع اشتراك نشط
        Store::query()
            ->whereNull('plan_id')
            ->update([
                'plan_id' => $enterprisePlan->id,
                'status' => Store::STATUS_ACTIVE,
                'subscription_ends_at' => now()->addYear()->toDateString(),
                'grace_period_days' => 3,
            ]);

        // إعدادات إصدار التطبيق العامة (Force Update)
        AppConfig::query()->firstOrCreate(['key' => 'min_app_version'], ['value' => '1.0.0']);
        AppConfig::query()->firstOrCreate(['key' => 'latest_app_version'], ['value' => '1.0.0']);
        AppConfig::query()->firstOrCreate(['key' => 'update_url'], ['value' => '']);
        AppConfig::query()->firstOrCreate(['key' => 'update_message_ar'], ['value' => 'يتوفر إصدار جديد ومحسّن من تطبيق المتجر الذكي، يرجى التحديث للمتابعة.']);
        AppConfig::query()->firstOrCreate(['key' => 'update_message_en'], ['value' => 'A newer version of Smart Store is required. Please update the app to continue.']);
        AppConfig::query()->firstOrCreate(['key' => 'support_phone'], ['value' => '+249912345678']);

        // إنشاء حساب المطور الرئيسي (Super Admin) للوحة /admin
        User::withoutStoreScope()->updateOrCreate(
            ['email' => 'superadmin@smartstore.sd'],
            [
                'name' => 'المطور العام (Super Admin)',
                'phone' => '0900000000',
                'password' => Hash::make('SuperAdmin@123'),
                'store_id' => null,
                'branch_id' => null,
                'locale' => 'ar',
                'is_active' => true,
                'is_super_admin' => true,
            ]
        );
    }
}
