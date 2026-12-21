<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول المنتجات (products)
 * يشمل التسعير الثلاثي: سعر التكلفة (cost_price)، سعر البيع (sale_price)،
 * وسعر الاستبدال (replacement_price) الضروري لمركز ذكاء رأس المال في بيئة التضخم،
 * بدقة مالية DECIMAL(15, 2) ودعم تعدد اللغات وتنبيهات انخفاض المخزون.
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول المنتجات والفهارس المركبة
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            // رمز المنتج الداخلي (SKU) والباركود الأساسي
            $table->string('sku', 60)->nullable();
            $table->string('barcode', 100)->nullable();
            // اسم ووصف المنتج باللغتين العربية والإنجليزية
            $table->string('name_ar', 200);
            $table->string('name_en', 200);
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            // الوحدة الأساسية (مثل: قطعة، كيس، عبوة، علبة)
            $table->string('base_unit_ar', 50)->default('قطعة');
            $table->string('base_unit_en', 50)->default('Piece');
            // الوزن ووحدة الوزن (مثل: 2 كجم، 1.5 لتر - مطابق لشاشة تفاصيل المنتج 4)
            $table->decimal('weight', 10, 3)->nullable();
            $table->string('weight_unit', 20)->nullable();
            // الأسعار بدقة مالية عالية DECIMAL(15, 2)
            $table->decimal('cost_price', 15, 2)->default(0.00);
            $table->decimal('sale_price', 15, 2)->default(0.00);
            // سعر الاستبدال / الجملة الحالي بالسوق (قابل لأن يكون فارغاً - لحساب قيمة المخزون وذكاء رأس المال)
            $table->decimal('replacement_price', 15, 2)->nullable();
            // الحد الأدنى للمخزون لإطلاق تنبيهات انخفاض المخزون (شاشة 14)
            $table->decimal('min_stock_level', 15, 3)->default(0.000);
            // نسبة الضريبة الخاصة بالمنتج (إن وجدت)
            $table->decimal('tax_rate', 5, 2)->default(0.00);
            // تفعيل تتبع تواريخ الصلاحية (FEFO) وتتبع المخزون
            $table->boolean('track_expiry')->default(true);
            $table->boolean('track_inventory')->default(true);
            // مسار صورة المنتج
            $table->string('image_path', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            // فهارس مركبة لتسريع البحث بالباركود ورمز SKU وتصفية الفئات داخل المتجر
            $table->index(['store_id', 'barcode'], 'idx_products_store_barcode');
            $table->index(['store_id', 'sku'], 'idx_products_store_sku');
            $table->index(['store_id', 'category_id', 'is_active'], 'idx_products_store_cat_active');
            $table->index(['store_id', 'is_active', 'deleted_at'], 'idx_products_store_active');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول المنتجات
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
