<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هجرة إنشاء جدول حركات المخزون (stock_movements)
 * يوثّق كل حركة دخول أو خروج للمخزون (شراء، بيع، مرتجع، تعديل جرد، تالف، تحويل بين الفروع، رصيد افتتاحي)
 * مع حفظ الرصيد قبل الحركة وبعدها لخدمة شاشة المخزون (5) وتقرير حركة المنتجات (11) والشفافية الكاملة.
 */
return new class extends Migration
{
    /**
     * تنفيذ الهجرة وإنشاء جدول حركات المخزون
     */
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_batch_id')->nullable()->constrained('product_batches')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // نوع الحركة: purchase, sale, sale_return, adjustment_in, adjustment_out, transfer_in, transfer_out, damage, opening_stock
            $table->string('type', 30);
            // مقدار التغير في الكمية بالوحدة الأساسية (موجب للإضافة مثل +50، وسالب للخصم مثل -2)
            $table->decimal('quantity_change', 15, 3);
            // المخزون قبل الحركة وبعد الحركة بدقة DECIMAL(15, 2) لعرض تفاصيل الحركة والتدقيق المحاسبي
            $table->decimal('stock_before', 15, 2)->default(0.00);
            $table->decimal('stock_after', 15, 2)->default(0.00);
            // تكلفة الوحدة عند تسجيل الحركة
            $table->decimal('unit_cost', 15, 2)->default(0.00);
            // ربط متعدد الأشكال (Polymorphic) بالمستند المرجعي (فاتورة بيع، فاتورة شراء، مرتجع...)
            $table->nullableMorphs('reference');
            $table->text('notes')->nullable();
            // حقول تتبع الأوفلاين
            $table->timestamp('client_created_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // فهارس مركبة لتسريع عرض أحدث الحركات في شاشة المخزون وكارت الصنف
            $table->index(
                ['store_id', 'branch_id', 'product_id', 'created_at'],
                'idx_stock_mov_prod_date'
            );
            $table->index(['store_id', 'type', 'created_at'], 'idx_stock_mov_type_date');
        });
    }

    /**
     * التراجع عن الهجرة وحذف جدول حركات المخزون
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
