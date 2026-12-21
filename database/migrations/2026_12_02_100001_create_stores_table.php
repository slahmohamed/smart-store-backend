<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول المتاجر (stores)
 * يمثل الكيان الأعلى في النظام لعزل بيانات كل متجر (Multi-Tenancy) مع إعدادات العملة واللغة والضرائب.
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول المتاجر مع الفهارس المطلوبة
     */
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table): void {
            $table->id();
            // معرّف عالمي فريد للمتجر لدعم المزامنة ومنع التعارض
            $table->uuid('uuid')->unique();
            // اسم المتجر باللغتين العربية والإنجليزية
            $table->string('name_ar', 150);
            $table->string('name_en', 150);
            // معرّف نصي فريد للمتجر (Slug)
            $table->string('slug', 160)->unique();
            // بيانات التواصل والعنوان ثنائي اللغة
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address_ar', 255)->nullable();
            $table->string('address_en', 255)->nullable();
            // البيانات القانونية والضريبية
            $table->string('tax_number', 60)->nullable();
            $table->string('commercial_register', 60)->nullable();
            // إعدادات العملة الافتراضية (الجنيه السوداني SDG / ج.س)
            $table->string('currency_code', 10)->default('SDG');
            $table->string('currency_symbol_ar', 20)->default('ج.س');
            $table->string('currency_symbol_en', 20)->default('SDG');
            // اللغة والمنطقة الزمنية الافتراضية للمتجر
            $table->string('default_locale', 10)->default('ar');
            $table->string('timezone', 60)->default('Africa/Khartoum');
            // نسبة الضريبة الافتراضية على المبيعات (بدقة عشرية)
            $table->decimal('default_tax_rate', 5, 2)->default(0.00);
            // مسار شعار المتجر
            $table->string('logo_path', 255)->nullable();
            // إعدادات إضافية بصيغة JSON (تنسيق التاريخ، تنسيق الأرقام، أيام تنبيه الصلاحية، المظهر الداكن)
            $table->json('settings')->nullable();
            // حالة تفعيل المتجر
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            // الحذف الناعم لحماية البيانات التاريخية والمالية
            $table->softDeletes();

            // فهرس مركب لتسريع الاستعلام عن المتاجر النشطة
            $table->index(['is_active', 'deleted_at'], 'idx_stores_active_deleted');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول المتاجر
     */
    public function down(): void
    {
        Schema::dropIfExists('stores');
    }
};
