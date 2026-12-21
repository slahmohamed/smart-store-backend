<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول طرق الدفع (payment_methods)
 * يدعم طرق الدفع الظاهرة في شاشة الدفع والإعدادات (نقداً، تحويل بنكي/بنكك، آجل، بطاقة، محفظة إلكترونية).
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول طرق الدفع
     */
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            // رمز برمجي فريد داخل المتجر (cash, bank_transfer, credit, card, mobile_wallet)
            $table->string('code', 40);
            // الاسم باللغتين العربية والإنجليزية
            $table->string('name_ar', 100);
            $table->string('name_en', 100);
            // نوع طريقة الدفع للربط المحاسبي (cash, bank_transfer, credit, card, mobile_wallet)
            $table->string('type', 30)->default('cash');
            // هل هي طريقة الدفع الافتراضية في شاشة نقطة البيع
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['store_id', 'code'], 'uq_payment_methods_store_code');
            $table->index(['store_id', 'is_active', 'sort_order'], 'idx_payment_methods_store_active');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول طرق الدفع
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
