<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ترحيل طبقة التحكم العليا للمطور (Super Admin / Landlord Layer):
 * 1. إنشاء جدول الباقات (plans) بحدود الفروع والمستخدمين والمنتجات وميزات JSON والسعر الشهري.
 * 2. إنشاء جدول إعدادات التطبيق العامة (app_configs) لإدارة أقل إصدار مسموح (min_app_version).
 * 3. تحديث جدول stores بإضافة حقول الباقة وحالة الاشتراك وفترة السماح وسبب الإيقاف بشكل آمن (Additive).
 * 4. تحديث جدول users بإضافة عمود is_super_admin لتمييز حساب المطور الرئيسي.
 */
return new class extends Migration
{
    /**
     * تنفيذ الترحيل الإضافي الآمن دون حذف أي بيانات قائمة
     */
    public function up(): void
    {
        // 1. إنشاء جدول الباقات (plans)
        if (!Schema::hasTable('plans')) {
            Schema::create('plans', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 120);
                $table->string('slug', 80)->unique();
                $table->unsignedInteger('max_branches')->default(1);
                $table->unsignedInteger('max_users')->default(5);
                $table->unsignedInteger('max_products')->default(500);
                $table->json('features')->nullable();
                $table->decimal('monthly_price', 15, 2)->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // 2. إنشاء جدول إعدادات المنصة والتطبيق العامة (app_configs)
        if (!Schema::hasTable('app_configs')) {
            Schema::create('app_configs', function (Blueprint $table): void {
                $table->id();
                $table->string('key', 100)->unique();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }

        // 3. إضافة حقول الباقة والاشتراك والإيقاف لجدول stores
        Schema::table('stores', function (Blueprint $table): void {
            if (!Schema::hasColumn('stores', 'plan_id')) {
                $table->foreignId('plan_id')->nullable()->after('id')->constrained('plans')->nullOnDelete();
            }
            if (!Schema::hasColumn('stores', 'status')) {
                $table->string('status', 20)->default('active')->after('is_active'); // active | suspended | expired
            }
            if (!Schema::hasColumn('stores', 'subscription_ends_at')) {
                $table->date('subscription_ends_at')->nullable()->after('status');
            }
            if (!Schema::hasColumn('stores', 'grace_period_days')) {
                $table->unsignedInteger('grace_period_days')->default(3)->after('subscription_ends_at');
            }
            if (!Schema::hasColumn('stores', 'suspension_reason')) {
                $table->text('suspension_reason')->nullable()->after('grace_period_days');
            }
        });

        // 4. إضافة عمود المطور العام (is_super_admin) لجدول users
        if (!Schema::hasColumn('users', 'is_super_admin')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('is_super_admin')->default(false)->after('is_active');
            });
        }
    }

    /**
     * التراجع الآمن عن أعمدة وجداول طبقة المطور
     */
    public function down(): void
    {
        if (Schema::hasColumn('users', 'is_super_admin')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('is_super_admin');
            });
        }

        Schema::table('stores', function (Blueprint $table): void {
            if (Schema::hasColumn('stores', 'plan_id')) {
                $table->dropConstrainedForeignId('plan_id');
            }
            foreach (['status', 'subscription_ends_at', 'grace_period_days', 'suspension_reason'] as $col) {
                if (Schema::hasColumn('stores', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('app_configs');
        Schema::dropIfExists('plans');
    }
};
