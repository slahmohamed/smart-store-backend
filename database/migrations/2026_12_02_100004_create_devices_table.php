<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول الأجهزة ونقاط البيع (devices)
 * يُستخدم لتسجيل أجهزة الكاشير (Android / iOS / Web) لضمان تسلسل فواتير فريد يشمل الفرع والجهاز
 * مثل (BR01-POS01-000001) حتى عند العمل أوفلاين بالكامل، مع رصد انحراف ساعة الجهاز.
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول الأجهزة
     */
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            // رمز الجهاز المختصر الفريد داخل الفرع (مثل POS01, MOB02)
            $table->string('device_code', 20);
            // اسم وصفي للجهاز (مثل: جهاز الكاشير الرئيسي)
            $table->string('name', 120);
            // نظام التشغيل (android, ios, web, desktop)
            $table->string('platform', 20)->default('android');
            // آخر رقم تسلسلي للفواتير صدر من هذا الجهاز لمنع التصادم
            $table->unsignedBigInteger('last_invoice_sequence')->default(0);
            // آخر وقت مزامنة ناجحة مع الخادم
            $table->timestamp('last_synced_at')->nullable();
            // آخر فرق مرصود بالثواني بين ساعة الجهاز وساعة الخادم
            $table->integer('last_clock_drift_seconds')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            // ضمان عدم تكرار رمز الجهاز داخل نفس الفرع والمتجر
            $table->unique(['store_id', 'branch_id', 'device_code'], 'uq_devices_store_branch_code');
            $table->index(['store_id', 'is_active'], 'idx_devices_store_active');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول الأجهزة
     */
    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
