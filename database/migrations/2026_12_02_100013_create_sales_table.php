<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول فواتير المبيعات (sales)
 * يدعم العمل أوفلاين عبر UUID فريد لمنع التكرار، وتسلسل فواتير يشمل الفرع والجهاز (BR01-POS01-000001)،
 * وحفظ client_created_at و synced_at و clock_drift_seconds لكشف تلاعب أو اختلاف ساعة الهاتف،
 * مع حفظ إجمالي التكلفة التاريخية وتكلفة الاستبدال والربح المحقق بدقة DECIMAL(15, 2).
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول فواتير المبيعات والفهارس المركبة
     */
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table): void {
            $table->id();
            // معرّف فريد عالمياً يمنع تكرار نفس الفاتورة عند إعادة المزامنة من الهاتف
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('devices')->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            // الكاشير الذي أنشأ الفاتورة
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // العميل (يمكن أن يكون العميل النقدي الافتراضي أو عميل آجل)
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            // رقم الفاتورة المركب يشمل الفرع والجهاز والتسلسل (مثل: BR01-POS01-000001)
            $table->string('invoice_number', 80);
            // الرقم التسلسلي الرقمي داخل الجهاز
            $table->unsignedBigInteger('sequence_number')->default(1);
            // حالة الفاتورة: completed (مكتملة), pending (معلقة), voided (ملغاة), partially_returned (مرتجع جزئي), returned (مرتجع كلي)
            $table->string('status', 30)->default('completed');
            // حالة السداد: paid (مدفوعة), partial (جزئية), unpaid (آجل بالكامل)
            $table->string('payment_status', 20)->default('paid');
            // القيم المالية بدقة DECIMAL(15, 2)
            $table->decimal('subtotal', 15, 2)->default(0.00);
            // نوع الخصم: fixed (مبلغ ثابت) أو percentage (نسبة مئوية)
            $table->string('discount_type', 20)->default('fixed');
            $table->decimal('discount_value', 15, 2)->default(0.00);
            $table->decimal('discount_amount', 15, 2)->default(0.00);
            $table->decimal('tax_amount', 15, 2)->default(0.00);
            // الإجمالي النهائي بعد الخصم والضريبة
            $table->decimal('total_amount', 15, 2)->default(0.00);
            // المبلغ المدفوع، الباقي المرتجع للعميل، والمتبقي الآجل كدين
            $table->decimal('paid_amount', 15, 2)->default(0.00);
            $table->decimal('change_amount', 15, 2)->default(0.00);
            $table->decimal('remaining_amount', 15, 2)->default(0.00);
            // تثبيت التكلفة التاريخية وتكلفة الاستبدال والربح لتقارير الأرباح ومركز ذكاء رأس المال
            $table->decimal('total_cost', 15, 2)->default(0.00);
            $table->decimal('total_replacement_cost', 15, 2)->default(0.00);
            $table->decimal('profit_amount', 15, 2)->default(0.00);
            $table->text('notes')->nullable();
            // حقول تتبع العمل الأوفلاين وانحراف الساعة
            $table->boolean('is_offline')->default(false);
            $table->timestamp('client_created_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->integer('clock_drift_seconds')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // فهرس فريد لرقم الفاتورة على مستوى المتجر
            $table->unique(['store_id', 'invoice_number'], 'uq_sales_store_invoice_num');
            // فهارس مركبة لتسريع لوحة التحكم وتقارير المبيعات والعملاء والمزامنة
            $table->index(['store_id', 'branch_id', 'created_at'], 'idx_sales_store_branch_date');
            $table->index(['store_id', 'status', 'created_at'], 'idx_sales_store_status_date');
            $table->index(['store_id', 'customer_id', 'payment_status'], 'idx_sales_store_cust_pay');
            $table->index(['store_id', 'shift_id'], 'idx_sales_store_shift');
            $table->index(['store_id', 'synced_at'], 'idx_sales_store_synced');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول فواتير المبيعات
     */
    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
