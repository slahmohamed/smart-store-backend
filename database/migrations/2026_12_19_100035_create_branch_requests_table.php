<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ترحيل إنشاء جدول طلبات فتح الفروع الجديدة (branch_requests)
 * في نموذج SaaS Multi-Tenant يتم إنشاء الفروع الجديدة حصراً عبر صاحب المنصة (Super Admin)،
 * بينما يرسل مالك المتجر طلباً عبر التطبيق يظهر في لوحة /admin للموافقة أو الرفض.
 */
return new class extends Migration
{
    /**
     * تنفيذ الترحيل وإنشاء جدول branch_requests مع الفهارس المركّبة
     */
    public function up(): void
    {
        if (Schema::hasTable('branch_requests')) {
            return;
        }

        Schema::create('branch_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('name_ar', 120);
            $table->string('name_en', 120)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address_ar', 255)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending'); // pending | approved | rejected
            $table->text('admin_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('created_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->timestamps();

            $table->index(['store_id', 'status'], 'idx_branch_requests_store_status');
            $table->index(['status', 'created_at'], 'idx_branch_requests_status_created');
        });
    }

    /**
     * التراجع عن الترحيل وحذف جدول branch_requests
     */
    public function down(): void
    {
        Schema::dropIfExists('branch_requests');
    }
};
