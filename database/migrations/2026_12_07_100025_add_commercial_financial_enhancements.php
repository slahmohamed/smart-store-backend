<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة التحسينات التجارية والمالية المتقدمة (AddCommercialFinancialEnhancements)
 * تضيف بشكل آمن دون حذف أي بيانات قائمة:
 * 1. alert_before_days في product_batches (الافتراضي 60 يوماً) مع التأكد من وجود manufacture_date.
 * 2. حقول العروض التلقائية (discount_percent, discount_start_date, discount_end_date) في products.
 * 3. حقل original_price في sale_items لتثبيت السعر الأصلي قبل خصم العرض.
 * 4. جدول product_price_histories لتوثيق تاريخ تغيّر أسعار الشراء والبيع تلقائياً.
 * 5. حقل expense_type (fixed_monthly | daily) في expenses لحساب التكلفة التشغيلية اليومية.
 * 6. حقول max_discount_percent و secondary_currency و exchange_rate و inflation_rate في store_settings.
 */
return new class extends Migration
{
    /**
     * تنفيذ التعديلات وإنشاء جدول سجل الأسعار
     */
    public function up(): void
    {
        // 1. تحديث جدول دفعات الصلاحية بحقل أيام التنبيه المسبق (الافتراضي 60 يوماً)
        Schema::table('product_batches', function (Blueprint $table): void {
            if (!Schema::hasColumn('product_batches', 'manufacture_date')) {
                $table->date('manufacture_date')->nullable()->after('batch_number');
            }
            if (!Schema::hasColumn('product_batches', 'alert_before_days')) {
                $table->unsignedSmallInteger('alert_before_days')->default(60)->after('expiry_date');
            }
        });

        // 2. تحديث جدول المنتجات بحقول العروض والخصومات التلقائية
        Schema::table('products', function (Blueprint $table): void {
            if (!Schema::hasColumn('products', 'discount_percent')) {
                $table->decimal('discount_percent', 5, 2)->default(0.00)->after('sale_price');
            }
            if (!Schema::hasColumn('products', 'discount_start_date')) {
                $table->date('discount_start_date')->nullable()->after('discount_percent');
            }
            if (!Schema::hasColumn('products', 'discount_end_date')) {
                $table->date('discount_end_date')->nullable()->after('discount_start_date');
            }
        });

        // 3. تثبيت السعر الأصلي قبل خصم العرض في بنود الفواتير
        Schema::table('sale_items', function (Blueprint $table): void {
            if (!Schema::hasColumn('sale_items', 'original_price')) {
                $table->decimal('original_price', 15, 2)->default(0.00)->after('returned_quantity');
            }
        });

        // 4. إنشاء جدول سجل تغيّر أسعار المنتجات (تاريخ تغير الشراء والبيع)
        Schema::create('product_price_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('old_cost_price', 15, 2)->default(0.00);
            $table->decimal('new_cost_price', 15, 2)->default(0.00);
            $table->decimal('old_sell_price', 15, 2)->default(0.00);
            $table->decimal('new_sell_price', 15, 2)->default(0.00);
            $table->string('reason', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            // فهرس مركب لتسريع استعلام سجل الأسعار حسب المتجر والمنتج والزمن
            $table->index(['store_id', 'product_id', 'created_at'], 'pph_store_product_created_idx');
        });

        // 5. تصنيف المصروفات إلى ثابتة شهرية (fixed_monthly) ويومية (daily)
        Schema::table('expenses', function (Blueprint $table): void {
            if (!Schema::hasColumn('expenses', 'expense_type')) {
                $table->string('expense_type', 20)->default('daily')->after('user_id');
                $table->index(['store_id', 'expense_type', 'expense_date'], 'exp_store_type_date_idx');
            }
        });

        // 6. إضافة سقف الخصم للكاشير + العملة الصعبة + سعر الصرف + نسبة التضخم لإعدادات المتجر
        Schema::table('store_settings', function (Blueprint $table): void {
            if (!Schema::hasColumn('store_settings', 'max_discount_percent')) {
                $table->decimal('max_discount_percent', 5, 2)->default(10.00)->after('default_tax_rate');
            }
            if (!Schema::hasColumn('store_settings', 'secondary_currency')) {
                $table->string('secondary_currency', 10)->default('USD')->after('currency_symbol_en');
            }
            if (!Schema::hasColumn('store_settings', 'exchange_rate')) {
                $table->decimal('exchange_rate', 15, 4)->default(2500.0000)->after('secondary_currency');
            }
            if (!Schema::hasColumn('store_settings', 'inflation_rate')) {
                $table->decimal('inflation_rate', 5, 2)->default(0.00)->after('exchange_rate');
            }
        });
    }

    /**
     * التراجع عن الهجرة بأمان
     */
    public function down(): void
    {
        Schema::dropIfExists('product_price_histories');

        Schema::table('product_batches', function (Blueprint $table): void {
            if (Schema::hasColumn('product_batches', 'alert_before_days')) {
                $table->dropColumn('alert_before_days');
            }
        });

        Schema::table('products', function (Blueprint $table): void {
            $cols = array_filter(
                ['discount_percent', 'discount_start_date', 'discount_end_date'],
                fn (string $c) => Schema::hasColumn('products', $c)
            );
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            if (Schema::hasColumn('sale_items', 'original_price')) {
                $table->dropColumn('original_price');
            }
        });

        Schema::table('expenses', function (Blueprint $table): void {
            if (Schema::hasColumn('expenses', 'expense_type')) {
                $table->dropIndex('exp_store_type_date_idx');
                $table->dropColumn('expense_type');
            }
        });

        Schema::table('store_settings', function (Blueprint $table): void {
            $cols = array_filter(
                ['max_discount_percent', 'secondary_currency', 'exchange_rate', 'inflation_rate'],
                fn (string $c) => Schema::hasColumn('store_settings', $c)
            );
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
