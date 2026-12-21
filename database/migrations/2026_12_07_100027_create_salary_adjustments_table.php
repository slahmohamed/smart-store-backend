<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ترحيل إنشاء جدول حركات الراتب (salary_adjustments)
 * يوثّق كافة الخصومات (فرق درج، سلفية، دين) والحوافز/المكافآت للموظف شهرياً مع السبب التفصيلي
 * وهوية المدير أو المالك الذي قام بتسجيل الحركة.
 */
return new class extends Migration
{
    /**
     * تنفيذ الترحيل وإنشاء جدول salary_adjustments
     */
    public function up(): void
    {
        Schema::create('salary_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            // نوع الحركة وتصنيفها والمبلغ والسبب
            $table->string('type', 20); // bonus | deduction
            $table->string('category', 30)->default('other'); // cash_shortage | advance | debt | incentive | other
            $table->decimal('amount', 15, 2);
            $table->text('reason');

            // تاريخ الحركة وشهر المحاسبة (YYYY-MM) للتجميع الدقيق
            $table->date('adjustment_date');
            $table->string('month_year', 7);

            $table->timestamps();

            $table->index(['store_id', 'user_id', 'month_year']);
            $table->index(['store_id', 'month_year']);
        });
    }

    /**
     * التراجع عن الترحيل وحذف الجدول
     */
    public function down(): void
    {
        Schema::dropIfExists('salary_adjustments');
    }
};
