<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول فواتير المشتريات (purchases)
 * مطابق لشاشات المشتريات وتفاصيل فاتورة الشراء (شاشة 9 و 10)،
 * يدعم حالات السداد (مدفوعة، جزئية، آجل)، وربط المورد، وتحديث المخزون والدفعات.
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول فواتير المشتريات
     */
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // رقم فاتورة الشراء الداخلي (مثل: PUR-BR01-10025)
            $table->string('invoice_number', 80);
            // رقم فاتورة المورد المرجعي (اختياري)
            $table->string('supplier_invoice_number', 80)->nullable();
            $table->date('purchase_date');
            // حالة الاستلام: received (مستلمة), ordered (تحت الطلب), cancelled (ملغاة)
            $table->string('status', 25)->default('received');
            // حالة السداد: paid (مدفوعة), partial (جزئية), unpaid (آجل)
            $table->string('payment_status', 20)->default('paid');
            // القيم المالية بدقة DECIMAL(15, 2)
            $table->decimal('subtotal', 15, 2)->default(0.00);
            $table->decimal('discount_amount', 15, 2)->default(0.00);
            $table->decimal('tax_amount', 15, 2)->default(0.00);
            $table->decimal('total_amount', 15, 2)->default(0.00);
            $table->decimal('paid_amount', 15, 2)->default(0.00);
            $table->decimal('remaining_amount', 15, 2)->default(0.00);
            // وسيلة الدفع: cash, bank_transfer, credit, card
            $table->string('payment_method', 30)->default('cash');
            $table->text('notes')->nullable();
            // حقول تتبع الأوفلاين
            $table->timestamp('client_created_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->integer('clock_drift_seconds')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['store_id', 'invoice_number'], 'uq_purchases_store_invoice');
            $table->index(['store_id', 'branch_id', 'purchase_date'], 'idx_purchases_branch_date');
            $table->index(['store_id', 'supplier_id', 'payment_status'], 'idx_purchases_supp_pay');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول فواتير المشتريات
     */
    public function down(): void
    {
        Schema::dropIfExists('purchases');
    }
};
