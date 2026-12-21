<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول سجل التدقيق الشامل (audit_logs)
 * سجل رقابي غير قابل للتعديل (Append-Only) يوثّق كل العمليات الحساسة:
 * إنشاء/تعديل/حذف الفواتير، تعديل الأسعار، تسوية المخزون، إغلاق الورديات، تغيير الصلاحيات،
 * وتعارضات المزامنة وانحراف ساعة الأجهزة، مع حفظ القيم القديمة والجديدة (JSON).
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول سجل التدقيق
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // نوع الحدث: created, updated, deleted, restored, login, logout, price_changed, stock_adjusted, shift_closed, sync_clock_drift
            $table->string('action', 60);
            // الكيان الذي وقع عليه الحدث عبر علاقة Polymorphic
            $table->nullableMorphs('auditable');
            // القيم قبل التعديل وبعده بصيغة JSON للمقارنة والتدقيق
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            // بيانات الجلسة والأمان
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            // بيانات وصفية إضافية (مثل: سبب التعديل، فرق الساعة المرصود، رقم الجهاز)
            $table->json('metadata')->nullable();
            // وقت حدوث العملية (بدون updated_at لأن سجل التدقيق للقراءة والإضافة فقط)
            $table->timestamp('created_at')->useCurrent();

            // فهارس مركبة لتسريع شاشة التدقيق وتتبع نشاط المستخدمين والكيانات
            $table->index(['store_id', 'created_at'], 'idx_audit_store_date');
            $table->index(['store_id', 'user_id', 'action'], 'idx_audit_store_user_action');
            $table->index(['store_id', 'auditable_type', 'auditable_id'], 'idx_audit_store_entity');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول سجل التدقيق
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
