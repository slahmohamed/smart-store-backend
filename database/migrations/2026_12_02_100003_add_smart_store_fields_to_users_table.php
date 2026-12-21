<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة توسعة جدول المستخدمين (users)
 * تضيف حقول عزل المتجر (store_id)، وتعدد الفروع (branch_id)، والمزامنة (uuid)،
 * ودعم تسجيل الدخول بالبصمة، واللغة المفضلة، والحذف الناعم (SoftDeletes).
 */
return new class extends Migration
{
    /**
     * إضافة الحقول والفهارس المركبة لجدول المستخدمين
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // معرّف فريد للمستخدم للمزامنة الآمنة
            $table->uuid('uuid')->nullable()->unique()->after('id');
            // ربط المستخدم بالمتجر والفرع (يقبل null في حالة مشرف النظام العام فقط)
            $table->foreignId('store_id')->nullable()->after('uuid')->constrained('stores')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->after('store_id')->constrained('branches')->nullOnDelete();
            // رقم الهاتف لتسجيل الدخول والتواصل
            $table->string('phone', 30)->nullable()->after('email');
            // اللغة المفضلة لواجهة المستخدم (ar أو en)
            $table->string('locale', 10)->default('ar')->after('password');
            // مسار الصورة الشخصية للمستخدم
            $table->string('avatar_path', 255)->nullable()->after('locale');
            // تفعيل تسجيل الدخول بالبصمة (مطابق لشاشة تسجيل الدخول 1)
            $table->boolean('biometric_enabled')->default(false)->after('avatar_path');
            // حالة نشاط الحساب (نشط / موقوف - مطابق لشاشة المستخدمين)
            $table->boolean('is_active')->default(true)->after('biometric_enabled');
            // آخر وقت تسجيل دخول للمراجعة الأمنية
            $table->timestamp('last_login_at')->nullable()->after('is_active');
            // الحذف الناعم للمستخدم للحفاظ على ارتباطه بالفواتير والورديات السابقة
            $table->softDeletes();

            // فهارس مركبة لتسريع الاستعلامات المعزولة حسب المتجر والفرع
            $table->index(['store_id', 'is_active'], 'idx_users_store_active');
            $table->index(['store_id', 'branch_id'], 'idx_users_store_branch');
            $table->index(['store_id', 'phone'], 'idx_users_store_phone');
        });
    }

    /**
     * التراجع عن التعديلات المضافة لجدول المستخدمين
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('idx_users_store_active');
            $table->dropIndex('idx_users_store_branch');
            $table->dropIndex('idx_users_store_phone');
            $table->dropForeign(['store_id']);
            $table->dropForeign(['branch_id']);
            $table->dropColumn([
                'uuid',
                'store_id',
                'branch_id',
                'phone',
                'locale',
                'avatar_path',
                'biometric_enabled',
                'is_active',
                'last_login_at',
                'deleted_at',
            ]);
        });
    }
};
