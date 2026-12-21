<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول بنود فواتير المبيعات (sale_items)
 * يحفظ لقطة تاريخية ثابتة لاسم المنتج والوحدة وسعر التكلفة (cost_price) وسعر الاستبدال (replacement_price)
 * وقت البيع تماماً؛ بحيث لا تتأثر تقارير الأرباح القديمة بتغيّر الأسعار لاحقاً، مع ربط الدفعة (FEFO).
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول بنود المبيعات
     */
    public function up(): void
    {
        Schema::create('sale_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_unit_id')->nullable()->constrained('product_units')->nullOnDelete();
            // الدفعة التي تم الخصم منها وفق نظام FEFO
            $table->foreignId('product_batch_id')->nullable()->constrained('product_batches')->nullOnDelete();
            // نسخة ثابتة من اسم المنتج والوحدة وقت البيع لحماية الإيصالات التاريخية
            $table->string('product_name_ar', 200);
            $table->string('product_name_en', 200)->nullable();
            $table->string('unit_name_ar', 60)->default('قطعة');
            $table->string('unit_name_en', 60)->default('Piece');
            // معامل التحويل والكمية المباعة والكمية المكافئة بالوحدة الأساسية والكمية المرتجعة
            $table->decimal('conversion_factor', 15, 4)->default(1.0000);
            $table->decimal('quantity', 15, 3);
            $table->decimal('base_quantity', 15, 3);
            $table->decimal('returned_quantity', 15, 3)->default(0.000);
            // تثبيت سعر البيع وسعر التكلفة وسعر الاستبدال وقت الفاتورة بدقة DECIMAL(15, 2)
            $table->decimal('unit_price', 15, 2);
            $table->decimal('cost_price', 15, 2);
            $table->decimal('replacement_price', 15, 2)->default(0.00);
            $table->decimal('discount_amount', 15, 2)->default(0.00);
            $table->decimal('tax_amount', 15, 2)->default(0.00);
            // إجماليات السطر (المبيعات، التكلفة، الربح المحقق)
            $table->decimal('line_total', 15, 2);
            $table->decimal('line_cost', 15, 2);
            $table->decimal('line_profit', 15, 2);
            $table->timestamps();
            $table->softDeletes();

            // فهارس مركبة لتسريع استرجاع بنود الفاتورة وتقارير حركة وأرباح المنتجات
            $table->index(['store_id', 'sale_id'], 'idx_sale_items_store_sale');
            $table->index(['store_id', 'product_id', 'created_at'], 'idx_sale_items_store_prod_date');
            $table->index(['store_id', 'product_batch_id'], 'idx_sale_items_store_batch');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول بنود المبيعات
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_items');
    }
};
