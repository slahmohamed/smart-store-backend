<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول فئات المنتجات (categories)
 * يدعم التصنيف الشجري (فئة رئيسية وفرعية) وتعدد اللغات (عربي / إنجليزي).
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول الفئات
     */
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            // ربط ذاتي لدعم الفئات الفرعية
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name_ar', 120);
            $table->string('name_en', 120);
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            // أيقونة ولون الفئة لعرضهما في واجهة التطبيق
            $table->string('icon', 60)->nullable();
            $table->string('color', 20)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            // فهرس مركب لتسريع استعلام الفئات حسب المتجر والفئة الأب
            $table->index(['store_id', 'parent_id', 'is_active'], 'idx_categories_store_parent_active');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول الفئات
     */
    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
