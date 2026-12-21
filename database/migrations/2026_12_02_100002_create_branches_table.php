<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول الفروع (branches)
 * يدعم تعدد الفروع داخل نفس المتجر مع رمز فرع قصير (code) يُستخدم في تسلسل الفواتير أوفلاين.
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول الفروع
     */
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            // ربط الفرع بالمتجر التابع له
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            // رمز الفرع المختصر (مثل BR01) ويُستخدم في ترقيم الفواتير الفريد
            $table->string('code', 20);
            // اسم الفرع باللغتين العربية والإنجليزية
            $table->string('name_ar', 150);
            $table->string('name_en', 150);
            // بيانات التواصل والعنوان
            $table->string('phone', 30)->nullable();
            $table->string('address_ar', 255)->nullable();
            $table->string('address_en', 255)->nullable();
            // تحديد هل هذا هو الفرع الرئيسي للمتجر
            $table->boolean('is_main')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            // فهرس فريد مركب يضمن عدم تكرار رمز الفرع داخل نفس المتجر
            $table->unique(['store_id', 'code'], 'uq_branches_store_code');
            // فهرس مركب لتسريع جلب الفروع النشطة للمتجر
            $table->index(['store_id', 'is_active'], 'idx_branches_store_active');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول الفروع
     */
    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
