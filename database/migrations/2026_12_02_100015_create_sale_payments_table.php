<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول دفعات الفاتورة / الدفع المختلط (sale_payments)
 * يمكّن العميل من سداد فاتورة واحدة بأكثر من وسيلة دفع في نفس الوقت
 * (مثلاً: جزء نقداً + جزء تحويل بنكك + جزء آجل) مع ربط كل دفعة بالوردية ورقم المرجع البنكي.
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول الدفع المختلط للمبيعات
     */
    public function up(): void
    {
        Schema::create('sale_payments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
            // نوع الدفع: cash (نقداً), bank_transfer (تحويل بنكي), credit (آجل), card (بطاقة), mobile_wallet (محفظة)
            $table->string('method_type', 30)->default('cash');
            // المبلغ المدفوع بهذه الوسيلة بدقة DECIMAL(15, 2)
            $table->decimal('amount', 15, 2);
            // رقم العملية أو الإشعار البنكي (مهم جداً لتحويلات بنكك والبطاقات)
            $table->string('reference_number', 100)->nullable();
            $table->text('notes')->nullable();
            // حقول تتبع الأوفلاين
            $table->timestamp('client_created_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // فهارس مركبة لتسريع مطابقة الصندوق وتقارير وسائل الدفع
            $table->index(['store_id', 'sale_id'], 'idx_sale_payments_store_sale');
            $table->index(['store_id', 'branch_id', 'method_type', 'created_at'], 'idx_sale_payments_method_date');
            $table->index(['store_id', 'shift_id'], 'idx_sale_payments_store_shift');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول دفعات المبيعات
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_payments');
    }
};
