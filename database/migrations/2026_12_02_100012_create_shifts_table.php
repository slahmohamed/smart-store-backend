<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول الورديات (shifts)
 * يضبط عملية فتح وإغلاق وردية الكاشير، الرصيد الافتتاحي، إجمالي المبيعات حسب وسيلة الدفع،
 * المرتجعات، المصروفات، تحصيلات الديون، وجرد الصندوق النقدي (العجز أو الفائض) مع دعم الأوفلاين.
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول الورديات
     */
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('devices')->nullOnDelete();
            // الكاشير الذي فتح الوردية
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // رقم تسلسلي فريد للوردية داخل المتجر (مثل SH-BR01-00001)
            $table->string('shift_number', 60);
            // حالة الوردية: open (مفتوحة), closed (مغلقة)
            $table->string('status', 20)->default('open');
            // المبالغ النقدية ومجاميع الوردية بدقة DECIMAL(15, 2)
            $table->decimal('opening_cash', 15, 2)->default(0.00);
            $table->decimal('expected_cash', 15, 2)->default(0.00);
            $table->decimal('actual_cash', 15, 2)->nullable();
            // فرق الجرد النقدي (actual_cash - expected_cash): سالب = عجز، موجب = فائض
            $table->decimal('cash_difference', 15, 2)->default(0.00);
            // ملخص عمليات الوردية لتسريع إغلاق الصندوق والتقارير
            $table->decimal('total_sales_cash', 15, 2)->default(0.00);
            $table->decimal('total_sales_bank', 15, 2)->default(0.00);
            $table->decimal('total_sales_card', 15, 2)->default(0.00);
            $table->decimal('total_sales_credit', 15, 2)->default(0.00);
            $table->decimal('total_returns', 15, 2)->default(0.00);
            $table->decimal('total_expenses', 15, 2)->default(0.00);
            $table->decimal('total_debt_collections', 15, 2)->default(0.00);
            // توقيتات فتح وإغلاق الوردية
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->text('notes')->nullable();
            // حقول المزامنة الأوفلاين لكشف اختلاف ساعة الهاتف
            $table->timestamp('client_created_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->integer('clock_drift_seconds')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['store_id', 'shift_number'], 'uq_shifts_store_number');
            // فهرس مركب للتحقق السريع من وجود وردية مفتوحة للمستخدم في الفرع
            $table->index(['store_id', 'branch_id', 'user_id', 'status'], 'idx_shifts_active_lookup');
            $table->index(['store_id', 'opened_at'], 'idx_shifts_store_opened');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول الورديات
     */
    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};
