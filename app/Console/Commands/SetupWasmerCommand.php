<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/**
 * أمر تهيئة بيئة الاستضافة على Wasmer (php artisan smartstore:setup-wasmer)
 * ينفّذ كافة خطوات ما بعد الرفع بأمان وترتيب صحيح:
 * 1. ضمان وجود مجلدات storage و bootstrap/cache بصلاحيات سليمة.
 * 2. تشغيل الترحيلات (migrate --force).
 * 3. تشغيل البذر الأساسي (الأدوار والصلاحيات + الباقات وحساب المطور + البيانات التجريبية اختيارياً).
 * 4. ربط التخزين العام وتخزين الكاش (config:cache و view:cache).
 */
class SetupWasmerCommand extends Command
{
    /**
     * توقيع الأمر وخياراته
     *
     * @var string
     */
    protected $signature = 'smartstore:setup-wasmer
                            {--with-demo : بذر بيانات المتجر التجريبي (owner@smartstore.sd / cashier@smartstore.sd) للاختبار}
                            {--skip-cache : تخطي بناء كاش الإعدادات}';

    /**
     * وصف الأمر بالعربية
     *
     * @var string
     */
    protected $description = 'تهيئة قاعدة البيانات والصلاحيات والمجلدات والكاش لتشغيل المتجر الذكي على Wasmer';

    /**
     * تنفيذ خطوات التهيئة بالترتيب الآمن
     *
     * @return int
     */
    public function handle(): int
    {
        $this->info('=== بدء تهيئة بيئة المتجر الذكي على Wasmer ===');

        // 1. ضمان وجود المجلدات الأساسية لـ Laravel
        foreach ([
            storage_path('framework/cache/data'),
            storage_path('framework/sessions'),
            storage_path('framework/views'),
            storage_path('logs'),
            storage_path('app/public'),
            base_path('bootstrap/cache'),
        ] as $dir) {
            if (!File::isDirectory($dir)) {
                File::makeDirectory($dir, 0775, true);
            }
        }
        $this->line('✓ تم التحقق من مجلدات storage و bootstrap/cache.');

        // 2. تنفيذ الترحيلات بوضع الإجبار الآمن لبيئة production
        $this->info('جارٍ تشغيل الترحيلات (php artisan migrate --force)...');
        Artisan::call('migrate', ['--force' => true]);
        $this->output->write(Artisan::output());

        // 3. بذر الأدوار والصلاحيات والباقات وحساب المطور العام (آمن للتكرار - Idempotent)
        $this->info('جارٍ بذر الأدوار والصلاحيات والباقات وحساب المطور العام...');
        Artisan::call('db:seed', ['--class' => 'RolesAndPermissionsSeeder', '--force' => true]);
        Artisan::call('db:seed', ['--class' => 'LandlordPlansAndAdminSeeder', '--force' => true]);

        if ($this->option('with-demo')) {
            $this->info('جارٍ بذر بيانات المتجر التجريبي للاختبار...');
            Artisan::call('db:seed', ['--class' => 'SmartStoreDemoSeeder', '--force' => true]);
        }

        // 4. إنشاء رابط التخزين العام للصور والمرفقات
        try {
            Artisan::call('storage:link');
        } catch (\Throwable) {
            // قد يكون الرابط موجوداً مسبقاً
        }

        // 5. تحسين الأداء عبر تخزين كاش الإعدادات والواجهات
        if (!$this->option('skip-cache')) {
            $this->info('جارٍ بناء كاش الإعدادات والواجهات (config:cache & view:cache)...');
            Artisan::call('config:cache');
            Artisan::call('view:cache');
        }

        $this->info('=== اكتملت تهيئة السيرفر بنجاح! افحص الآن المسار: GET /api/health ===');

        return self::SUCCESS;
    }
}
