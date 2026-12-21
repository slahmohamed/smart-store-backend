<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ترحيل نظام الربط بالجهاز والتفعيل الأونلاين (Online Device Binding & Hardware Licensing)
 * - يضيف عمود max_devices إلى جدول الباقات (plans) لتحديد الحد الأقصى للأجهزة المسموح بها لكل متجر.
 * - يُنشئ جدول authorized_devices لحفظ البصمة الفريدة لكل هاتف/كمبيوتر وحالة تفعيله (pending / approved / revoked).
 */
return new class extends Migration
{
    /**
     * تنفيذ الترحيل الإضافي الآمن دون مسح أي بيانات قائمة
     */
    public function up(): void
    {
        // 1. إضافة عمود الحد الأقصى للأجهزة المربوطة إلى جدول الباقات (الافتراضي جهازان)
        if (!Schema::hasColumn('plans', 'max_devices')) {
            Schema::table('plans', function (Blueprint $table): void {
                $table->unsignedInteger('max_devices')->default(2)->after('max_products');
            });
        }

        // 2. إنشاء جدول الأجهزة المصرّح لها لكل متجر مع فهرس فريد (store_id, device_uuid)
        if (!Schema::hasTable('authorized_devices')) {
            Schema::create('authorized_devices', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('device_uuid', 128);
                $table->string('device_name', 150)->default('جهاز غير معرّف');
                $table->string('platform', 30)->default('android'); // android | windows | ios
                $table->string('status', 20)->default('pending'); // pending | approved | revoked
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamps();

                // فهرس فريد يضمن عدم تكرار نفس بصمة الجهاز داخل نفس المتجر
                $table->unique(['store_id', 'device_uuid'], 'authorized_devices_store_uuid_unique');
                // فهرس لتسريع عرض الأجهزة المعلّقة والمفعّلة في لوحة المطور العام
                $table->index(['status', 'created_at'], 'authorized_devices_status_created_idx');
            });
        }
    }

    /**
     * التراجع الآمن عن الترحيل
     */
    public function down(): void
    {
        Schema::dropIfExists('authorized_devices');

        if (Schema::hasColumn('plans', 'max_devices')) {
            Schema::table('plans', function (Blueprint $table): void {
                $table->dropColumn('max_devices');
            });
        }
    }
};
