<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول دفعات الصلاحية للمنتجات (product_batches)
 * يطبق نظام الصرف بالأول انتهاءً أولاً (FEFO - First Expired, First Out) على مستوى كل فرع،
 * مع تخزين الكمية المتبقية وتكلفة الشراء وسعر الاستبدال الخاص بكل دفعة، وفهرس مركب لتسريع lockForUpdate().
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول دفعات الصلاحية
     */
    public function up(): void
    {
        Schema::create('product_batches', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            // رقم الدفعة / التشغيلة
            $table->string('batch_number', 80);
            // تاريخ الإنتاج وتاريخ انتهاء الصلاحية (null للمنتجات التي لا تنتهي صلاحيتها)
            $table->date('manufacture_date')->nullable();
            $table->date('expiry_date')->nullable();
            // الكمية الأولية عند الاستلام والكمية المتبقية حالياً (بالوحدة الأساسية)
            $table->decimal('initial_quantity', 15, 3)->default(0.000);
            $table->decimal('remaining_quantity', 15, 3)->default(0.000);
            // تكلفة الدفعة الفعلية وسعر الاستبدال بدقة مالية DECIMAL(15, 2)
            $table->decimal('cost_price', 15, 2)->default(0.00);
            $table->decimal('replacement_price', 15, 2)->default(0.00);
            // تاريخ استلام الدفعة في الفرع
            $table->timestamp('received_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            // فهرس مركب أساسي لاستعلامات FEFO (ترتيب حسب تاريخ الصلاحية مع lockForUpdate داخل المعاملة)
            $table->index(
                ['store_id', 'branch_id', 'product_id', 'expiry_date'],
                'idx_batches_fefo_lookup'
            );
            // فهرس مركب لحساب الأرصدة المتاحة وتنبيهات انتهاء الصلاحية
            $table->index(
                ['store_id', 'branch_id', 'remaining_quantity', 'expiry_date'],
                'idx_batches_stock_expiry'
            );
            // منع تكرار نفس رقم الدفعة لنفس المنتج داخل نفس الفرع
            $table->unique(
                ['store_id', 'branch_id', 'product_id', 'batch_number'],
                'uq_batches_store_branch_prod_num'
            );
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول دفعات الصلاحية
     */
    public function down(): void
    {
        Schema::dropIfExists('product_batches');
    }
};
