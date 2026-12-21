<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول إعدادات المتجر (store_settings)
 * يجمع إعدادات المتجر المطابقة لشاشات الإعدادات واللغة والنسخ الاحتياطي والضرائب (الشاشات 15–18)،
 * بما في ذلك المنطقة الزمنية (timezone) الافتراضية Africa/Khartoum وحقل البلد (country).
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول إعدادات المتجر
     */
    public function up(): void
    {
        Schema::create('store_settings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            // ربط فريد 1-إلى-1 مع جدول المتاجر لعزل إعدادات كل متجر
            $table->foreignId('store_id')->unique()->constrained('stores')->cascadeOnDelete();
            // البلد والمنطقة الزمنية الافتراضية (السودان / Africa/Khartoum)
            $table->string('country', 100)->default('السودان');
            $table->string('timezone', 60)->default('Africa/Khartoum');
            // إعدادات اللغة وتنسيق الأرقام والعملة والتاريخ (شاشة اللغة 18)
            $table->string('locale', 10)->default('ar');
            $table->string('currency_code', 10)->default('SDG');
            $table->string('currency_symbol_ar', 20)->default('ج.س');
            $table->string('currency_symbol_en', 20)->default('SDG');
            $table->string('number_format', 30)->default('1,234.56');
            $table->string('date_format', 30)->default('d/m/Y');
            // إعدادات الضرائب والرسوم (شاشة الإعدادات 15)
            $table->boolean('tax_enabled')->default(false);
            $table->decimal('default_tax_rate', 5, 2)->default(0.00);
            // إعدادات تنبيهات المخزون والصلاحية (شاشة 14)
            $table->unsignedInteger('expiry_alert_days')->default(30);
            $table->boolean('low_stock_alert_enabled')->default(true);
            $table->boolean('allow_negative_stock')->default(false);
            // إعدادات المظهر الداكن والنسخ الاحتياطي (شاشات 17 و 18)
            $table->boolean('dark_mode')->default(false);
            $table->boolean('auto_backup_enabled')->default(true);
            $table->timestamp('last_backup_at')->nullable();
            // نصوص رأس وتذييل إيصال البيع باللغتين (شاشة 8)
            $table->string('receipt_header_ar', 255)->nullable();
            $table->string('receipt_header_en', 255)->nullable();
            $table->string('receipt_footer_ar', 255)->nullable();
            $table->string('receipt_footer_en', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            // فهرس مركب لتسريع جلب إعدادات المتجر حسب البلد والمنطقة الزمنية
            $table->index(['store_id', 'country', 'timezone'], 'idx_store_settings_geo');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول إعدادات المتجر
     */
    public function down(): void
    {
        Schema::dropIfExists('store_settings');
    }
};
