<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ترحيل إضافي آمن لإضافة حقل feature_overrides (JSON) إلى جدول stores
 * يتيح للمطور العام تشغيل أو إيقاف أي ميزة بشكل فردي لكل متجر على حدة
 * مع إمكانية تجاوز إعدادات الباقة الافتراضية دون التأثير على باقي المتاجر.
 */
return new class extends Migration
{
    /**
     * تنفيذ الترحيل الإضافي الآمن
     */
    public function up(): void
    {
        if (!Schema::hasColumn('stores', 'feature_overrides')) {
            Schema::table('stores', function (Blueprint $table): void {
                $table->json('feature_overrides')->nullable()->after('suspension_reason');
            });
        }
    }

    /**
     * التراجع الآمن عن العمود المضاف
     */
    public function down(): void
    {
        if (Schema::hasColumn('stores', 'feature_overrides')) {
            Schema::table('stores', function (Blueprint $table): void {
                $table->dropColumn('feature_overrides');
            });
        }
    }
};
