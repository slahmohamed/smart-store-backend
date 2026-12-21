<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * الباذر الرئيسي لقاعدة البيانات (DatabaseSeeder)
 * يقوم بتشغيل باذر الأدوار والصلاحيات أولاً ثم باذر البيانات التجريبية الواقعية لنظام "المتجر الذكي".
 */
class DatabaseSeeder extends Seeder
{
    /**
     * تشغيل جميع بذور قاعدة البيانات بالترتيب الصحيح
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            LandlordPlansAndAdminSeeder::class,
            SmartStoreDemoSeeder::class,
        ]);
    }
}
