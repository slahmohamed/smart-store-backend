<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول الموردين (suppliers)
 * يدير بيانات الموردين لفواتير المشتريات (شاشة 9 و 10) ويتتبع الرصيد المستحق لكل مورد (current_balance).
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول الموردين
     */
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            // اسم المورد باللغتين العربية والإنجليزية
            $table->string('name_ar', 150);
            $table->string('name_en', 150)->nullable();
            // اسم الشخص المسؤول عن التواصل لدى المورد
            $table->string('contact_person', 120)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address_ar', 255)->nullable();
            $table->string('address_en', 255)->nullable();
            $table->string('tax_number', 60)->nullable();
            // الرصيد المستحق للمورد على المتجر (الموجب يعني التزام مالي على المتجر)
            $table->decimal('current_balance', 15, 2)->default(0.00);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // فهارس مركبة لتسريع الاستعلام عن الموردين وأرصدتهم
            $table->index(['store_id', 'phone'], 'idx_suppliers_store_phone');
            $table->index(['store_id', 'is_active'], 'idx_suppliers_store_active');
            $table->index(['store_id', 'current_balance'], 'idx_suppliers_store_balance');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول الموردين
     */
    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
