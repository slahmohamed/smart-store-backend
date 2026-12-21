<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول العملاء (customers)
 * يدعم العميل النقدي الافتراضي (is_default) وعملاء البيع الآجل مع سقف الائتمان (credit_limit)
 * وتتبع الرصيد المدين الحالي (current_balance) بدقة مالية DECIMAL(15, 2).
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول العملاء
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            // اسم العميل باللغتين العربية والإنجليزية
            $table->string('name_ar', 150);
            $table->string('name_en', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address_ar', 255)->nullable();
            $table->string('address_en', 255)->nullable();
            // سقف البيع الآجل المسموح به للعميل (0 يعني بدون سقف محدد أو نقدي فقط حسب سياسة المتجر)
            $table->decimal('credit_limit', 15, 2)->default(0.00);
            // الرصيد الحالي المستحق على العميل (الموجب يعني دين على العميل لصالح المتجر)
            $table->decimal('current_balance', 15, 2)->default(0.00);
            // تحديد العميل النقدي الافتراضي لنقطة البيع
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // فهارس مركبة للبحث السريع برقم الهاتف وتقارير الديون والعميل الافتراضي
            $table->index(['store_id', 'phone'], 'idx_customers_store_phone');
            $table->index(['store_id', 'is_default'], 'idx_customers_store_default');
            $table->index(['store_id', 'current_balance'], 'idx_customers_store_balance');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول العملاء
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
