<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ترحيل منظومة الذكاء المالي الاستباقي وفك الوحدات التلقائي (Financial Intelligence & Unit Conversion)
 * - إضافة حقول فك الوحدات وتكلفة الاستبدال (purchase_unit, sell_unit, conversion_factor, replacement_cost) لجدول products بأمان دون مسح البيانات القديمة.
 * - إضافة حقول تثبيت التكلفة وتكلفة الاستبدال لحظة البيع (cost_price_at_sale, replacement_cost_at_sale) لجدول sale_items.
 * - إنشاء جدول التنبيهات المالية الاستباقية (financial_alerts) المعزول بالمتجر والفرع.
 */
return new class extends Migration
{
    /**
     * تنفيذ الترحيل الإضافي الآمن وترحيل القيم المرجعية للسجلات القائمة
     */
    public function up(): void
    {
        // 1. إضافة حقول فك الوحدات وتكلفة الاستبدال إلى جدول products
        Schema::table('products', function (Blueprint $table): void {
            if (!Schema::hasColumn('products', 'purchase_unit')) {
                $table->string('purchase_unit', 60)->default('وحدة')->after('base_unit_en');
            }
            if (!Schema::hasColumn('products', 'sell_unit')) {
                $table->string('sell_unit', 60)->default('حبة')->after('purchase_unit');
            }
            if (!Schema::hasColumn('products', 'conversion_factor')) {
                $table->decimal('conversion_factor', 10, 3)->default(1.000)->after('sell_unit');
            }
            if (!Schema::hasColumn('products', 'replacement_cost')) {
                $table->decimal('replacement_cost', 15, 2)->nullable()->after('replacement_price');
            }
        });

        // تعبئة replacement_cost و sell_unit تلقائياً للمنتجات الموجودة مسبقاً حفاظاً على استمرارية البيانات
        DB::table('products')
            ->whereNull('replacement_cost')
            ->update([
                'replacement_cost' => DB::raw('COALESCE(replacement_price, cost_price, 0)'),
            ]);

        // 2. إضافة حقول تثبيت التكلفة وتكلفة الاستبدال لحظة البيع إلى جدول sale_items
        Schema::table('sale_items', function (Blueprint $table): void {
            if (!Schema::hasColumn('sale_items', 'cost_price_at_sale')) {
                $table->decimal('cost_price_at_sale', 15, 2)->default(0)->after('cost_price');
            }
            if (!Schema::hasColumn('sale_items', 'replacement_cost_at_sale')) {
                $table->decimal('replacement_cost_at_sale', 15, 2)->default(0)->after('replacement_price');
            }
        });

        // تعبئة قيم sale_items التاريخية من الأعمدة القائمة حتى تعمل تقارير الفترات السابقة بدقة
        DB::table('sale_items')
            ->where('cost_price_at_sale', 0)
            ->update([
                'cost_price_at_sale' => DB::raw('COALESCE(cost_price, 0)'),
                'replacement_cost_at_sale' => DB::raw('COALESCE(replacement_price, cost_price, 0)'),
            ]);

        // 3. إنشاء جدول التنبيهات المالية الاستباقية (financial_alerts)
        if (!Schema::hasTable('financial_alerts')) {
            Schema::create('financial_alerts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->string('type', 40); // capital_erosion | margin_compression | liquidity_summary
                $table->string('severity', 20)->default('warning'); // warning | critical | info
                $table->string('title', 200);
                $table->text('message');
                $table->boolean('is_read')->default(false);
                $table->timestamps();

                $table->index(['store_id', 'is_read', 'created_at'], 'idx_fin_alerts_store_read_created');
                $table->index(['store_id', 'product_id', 'type'], 'idx_fin_alerts_store_prod_type');
            });
        }
    }

    /**
     * التراجع الآمن عن الترحيل
     */
    public function down(): void
    {
        Schema::dropIfExists('financial_alerts');

        Schema::table('sale_items', function (Blueprint $table): void {
            foreach (['replacement_cost_at_sale', 'cost_price_at_sale'] as $col) {
                if (Schema::hasColumn('sale_items', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('products', function (Blueprint $table): void {
            foreach (['replacement_cost', 'conversion_factor', 'sell_unit', 'purchase_unit'] as $col) {
                if (Schema::hasColumn('products', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
