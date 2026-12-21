<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول بنود مرتجعات المبيعات (sale_return_items)
 * يربط كل صنف مرتجع بالبند الأصلي في الفاتورة وبالدفعة (product_batch_id) لضمان دقة إعادة المخزون والتكلفة.
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول بنود مرتجعات المبيعات
     */
    public function up(): void
    {
        Schema::create('sale_return_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('sale_return_id')->constrained('sale_returns')->cascadeOnDelete();
            // الربط بالبند الأصلي في فاتورة البيع للتحقق من عدم إرجاع كمية أكبر من المباعة
            $table->foreignId('sale_item_id')->constrained('sale_items')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_unit_id')->nullable()->constrained('product_units')->nullOnDelete();
            $table->foreignId('product_batch_id')->nullable()->constrained('product_batches')->nullOnDelete();
            // الكمية المرتجعة بوحدة البيع والكمية المكافئة بالوحدة الأساسية
            $table->decimal('quantity', 15, 3);
            $table->decimal('base_quantity', 15, 3);
            // سعر الوحدة والتكلفة المثبتة وقت الإرجاع بدقة DECIMAL(15, 2)
            $table->decimal('unit_price', 15, 2);
            $table->decimal('cost_price', 15, 2);
            $table->decimal('line_total', 15, 2);
            // هل تمت إعادة هذا الصنف للمخزون فعلياً
            $table->boolean('restocked')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['store_id', 'sale_return_id'], 'idx_return_items_store_ret');
            $table->index(['store_id', 'sale_item_id'], 'idx_return_items_store_sitem');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول بنود مرتجعات المبيعات
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_return_items');
    }
};
