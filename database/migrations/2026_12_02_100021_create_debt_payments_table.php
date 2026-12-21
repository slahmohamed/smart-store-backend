<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول سداد الديون (debt_payments)
 * يدير سندات قبض ديون العملاء (in_from_customer) وسندات دفع مستحقات الموردين (out_to_supplier)
 * عبر علاقة Polymorphic (payable) مع حفظ الرصيد قبل وبعد السداد وربطها بالوردية لتطابق الصندوق.
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول سداد الديون
     */
    public function up(): void
    {
        Schema::create('debt_payments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // الطرف المعني بالسداد: Customer أو Supplier عبر Polymorphic
            $table->morphs('payable');
            // ربط اختياري بفاتورة بيع أو فاتورة شراء محددة إن كان السداد مخصصاً لفاتورة بعينها
            $table->foreignId('reference_sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->foreignId('reference_purchase_id')->nullable()->constrained('purchases')->nullOnDelete();
            // اتجاه الحركة المالية: in_from_customer (تحصيل من عميل), out_to_supplier (سداد لمورد)
            $table->string('direction', 30);
            // قيمة السداد والرصيد قبل وبعد العملية بدقة DECIMAL(15, 2)
            $table->decimal('amount', 15, 2);
            $table->decimal('balance_before', 15, 2)->default(0.00);
            $table->decimal('balance_after', 15, 2)->default(0.00);
            // وسيلة الدفع: cash, bank_transfer, card, mobile_wallet
            $table->string('payment_method', 30)->default('cash');
            $table->string('reference_number', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('paid_at');
            // حقول تتبع الأوفلاين
            $table->timestamp('client_created_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->integer('clock_drift_seconds')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // فهارس مركبة لكشوف حساب العملاء والموردين وجرد الوردية
            $table->index(['store_id', 'payable_type', 'payable_id', 'paid_at'], 'idx_debt_pay_payable_date');
            $table->index(['store_id', 'branch_id', 'direction', 'paid_at'], 'idx_debt_pay_dir_date');
            $table->index(['store_id', 'shift_id'], 'idx_debt_pay_store_shift');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول سداد الديون
     */
    public function down(): void
    {
        Schema::dropIfExists('debt_payments');
    }
};
