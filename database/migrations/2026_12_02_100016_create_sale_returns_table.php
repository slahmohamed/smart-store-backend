<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول مرتجعات المبيعات (sale_returns)
 * يدير المرتجعات الجزئية أو الكلية المرتبطة بفاتورة بيع أصلية مع تحديد طريقة الاسترداد
 * (نقداً، تحويل بنكي، تخفيض رصيد العميل الآجل) وإعادة الكمية للمخزون والدفعة الأصلية.
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول مرتجعات المبيعات
     */
    public function up(): void
    {
        Schema::create('sale_returns', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('devices')->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            // الفاتورة الأصلية التي تم الإرجاع منها
            $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
            // المستخدم الذي نفّذ عملية الإرجاع
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            // رقم إشعار المرتجع الفريد داخل المتجر (مثل: RET-BR01-00001)
            $table->string('return_number', 80);
            $table->string('reason', 255)->nullable();
            // إجمالي قيمة البضاعة المرتجعة والمبلغ المسترد فعلياً بدقة DECIMAL(15, 2)
            $table->decimal('total_amount', 15, 2)->default(0.00);
            $table->decimal('refunded_amount', 15, 2)->default(0.00);
            // وسيلة الاسترداد: cash (نقداً), bank_transfer (تحويل بنكي), credit_adjustment (خصم من الدين), card (بطاقة)
            $table->string('refund_method', 30)->default('cash');
            // هل تُعاد الأصناف المرتجعة إلى المخزون القابل للبيع (false في حالة التالف)
            $table->boolean('restock_inventory')->default(true);
            // حالة المرتجع: completed (مكتمل), cancelled (ملغى)
            $table->string('status', 20)->default('completed');
            // حقول تتبع الأوفلاين
            $table->timestamp('client_created_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->integer('clock_drift_seconds')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['store_id', 'return_number'], 'uq_sale_returns_store_num');
            $table->index(['store_id', 'sale_id'], 'idx_sale_returns_store_sale');
            $table->index(['store_id', 'branch_id', 'created_at'], 'idx_sale_returns_branch_date');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول مرتجعات المبيعات
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_returns');
    }
};
