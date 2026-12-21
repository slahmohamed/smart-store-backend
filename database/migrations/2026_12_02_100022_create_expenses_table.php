<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول المصروفات التشغيلية (expenses)
 * يوثّق مصروفات المتجر (إيجار، كهرباء، رواتب، نقل، صيانة...) باللغتين العربية والإنجليزية
 * مع ربطها بالفرع والوردية لتدخل بدقة في تقرير الأرباح والخسائر وجرد الصندوق.
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول المصروفات
     */
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // تصنيف وعنوان المصروف باللغتين
            $table->string('category_ar', 100);
            $table->string('category_en', 100)->nullable();
            $table->string('title_ar', 180);
            $table->string('title_en', 180)->nullable();
            // قيمة المصروف بدقة مالية DECIMAL(15, 2)
            $table->decimal('amount', 15, 2);
            // وسيلة الصرف: cash, bank_transfer, card, mobile_wallet
            $table->string('payment_method', 30)->default('cash');
            $table->string('reference_number', 100)->nullable();
            $table->date('expense_date');
            $table->text('notes')->nullable();
            // مسار صورة الإيصال أو الفاتورة المرفقة
            $table->string('receipt_path', 255)->nullable();
            // حقول تتبع الأوفلاين
            $table->timestamp('client_created_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->integer('clock_drift_seconds')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // فهارس مركبة لتقارير المصروفات والأرباح والخسائر والورديات
            $table->index(['store_id', 'branch_id', 'expense_date'], 'idx_expenses_branch_date');
            $table->index(['store_id', 'shift_id'], 'idx_expenses_store_shift');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول المصروفات
     */
    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
