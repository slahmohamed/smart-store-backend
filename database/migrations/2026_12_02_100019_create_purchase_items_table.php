<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول بنود فواتير المشتريات (purchase_items)
 * يخزن تفاصيل كل صنف تم شراؤه مع رقم الدفعة وتاريخ الصلاحية وتكلفة الشراء وسعر الاستبدال المحدّث
 * ومعامل تحويل الوحدة لإضافة الكميات إلى جدول product_batches بنظام FEFO.
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول بنود المشتريات
     */
    public function up(): void
    {
        Schema::create('purchase_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('purchase_id')->constrained('purchases')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_unit_id')->nullable()->constrained('product_units')->nullOnDelete();
            // الدفعة المنشأة أو المحدثة من هذا البند في product_batches
            $table->foreignId('product_batch_id')->nullable()->constrained('product_batches')->nullOnDelete();
            $table->string('batch_number', 80)->nullable();
            $table->date('expiry_date')->nullable();
            // الكمية المشتراة بوحدة الشراء، معامل التحويل، والكمية المكافئة بالوحدة الأساسية
            $table->decimal('quantity', 15, 3);
            $table->decimal('conversion_factor', 15, 4)->default(1.0000);
            $table->decimal('base_quantity', 15, 3);
            // الأسعار والتكاليف بدقة مالية DECIMAL(15, 2)
            $table->decimal('cost_price', 15, 2);
            $table->decimal('sale_price', 15, 2)->nullable();
            $table->decimal('replacement_price', 15, 2)->nullable();
            $table->decimal('discount_amount', 15, 2)->default(0.00);
            $table->decimal('tax_amount', 15, 2)->default(0.00);
            $table->decimal('line_total', 15, 2);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['store_id', 'purchase_id'], 'idx_purchase_items_store_pur');
            $table->index(['store_id', 'product_id'], 'idx_purchase_items_store_prod');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول بنود المشتريات
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_items');
    }
};
