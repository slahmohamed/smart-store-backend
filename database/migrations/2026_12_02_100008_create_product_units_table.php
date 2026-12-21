<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول تعدد وحدات القياس للمنتج (product_units)
 * يسمح ببيع وشراء نفس المنتج بوحدات متعددة (مثل: قطعة = 1، دستة = 12، كرتونة = 24)
 * مع باركود وسعر بيع وتكلفة مستقلة لكل وحدة، ومعامل تحويل دقيق للوحدة الأساسية.
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول وحدات المنتج
     */
    public function up(): void
    {
        Schema::create('product_units', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            // اسم الوحدة باللغتين (مثل: قطعة / كرتونة)
            $table->string('name_ar', 60);
            $table->string('name_en', 60);
            // باركود مستقل لهذه الوحدة (مثلاً باركود الكرتونة يختلف عن باركود القطعة)
            $table->string('barcode', 100)->nullable();
            // معامل التحويل إلى الوحدة الأساسية (مثال: كرتونة تحتوي 12 قطعة -> 12.0000)
            $table->decimal('conversion_factor', 15, 4)->default(1.0000);
            // أسعار الوحدة بدقة مالية DECIMAL(15, 2)
            $table->decimal('cost_price', 15, 2)->default(0.00);
            $table->decimal('sale_price', 15, 2)->default(0.00);
            $table->decimal('replacement_price', 15, 2)->default(0.00);
            // تحديد هل هي الوحدة الأساسية أو الافتراضية للبيع أو الشراء
            $table->boolean('is_base_unit')->default(false);
            $table->boolean('is_default_sale')->default(false);
            $table->boolean('is_default_purchase')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            // فهارس مركبة لتسريع البحث بباركود الوحدة وجلب وحدات المنتج
            $table->index(['store_id', 'product_id', 'is_active'], 'idx_product_units_store_prod');
            $table->index(['store_id', 'barcode'], 'idx_product_units_store_barcode');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول وحدات المنتج
     */
    public function down(): void
    {
        Schema::dropIfExists('product_units');
    }
};
