<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ترحيل إنشاء جدولي جرد المخزون (stocktakes و stocktake_items)
 * يدعم الجرد الشامل للمتجر أو الجرد الجزئي لقسم محدد (category_id) مع العزل التام بـ store_id،
 * وتوثيق قيمة العجز والفائض بالتكلفة وأسباب الفروقات لكل صنف.
 */
return new class extends Migration
{
    /**
     * تنفيذ الترحيل وإنشاء جدولي stocktakes و stocktake_items
     */
    public function up(): void
    {
        Schema::create('stocktakes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // null = جرد شامل لجميع منتجات المتجر، أو معرّف قسم لجرد جزئي
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('status', 20)->default('draft'); // draft | completed
            $table->decimal('total_shortage_value', 15, 2)->default(0);
            $table->decimal('total_surplus_value', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'status', 'created_at'], 'idx_stocktakes_store_status');
        });

        Schema::create('stocktake_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('stocktake_id')->constrained('stocktakes')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('system_quantity', 15, 3)->default(0);
            $table->decimal('actual_quantity', 15, 3)->default(0);
            // الفرق = الكمية الفعلية - الكمية المسجلة في النظام (سالب = عجز، موجب = فائض)
            $table->decimal('difference', 15, 3)->default(0);
            $table->decimal('unit_cost', 15, 2)->default(0);
            // الأثر المالي = الفرق × سعر التكلفة
            $table->decimal('financial_impact', 15, 2)->default(0);
            // سبب الفرق: damaged | expired | sale_error | unexplained | surplus
            $table->string('reason', 30)->nullable();
            $table->timestamps();

            $table->unique(['stocktake_id', 'product_id'], 'uq_stocktake_items_session_product');
            $table->index(['store_id', 'stocktake_id'], 'idx_stocktake_items_store_session');
        });
    }

    /**
     * التراجع عن الترحيل وحذف جدولي الجرد
     */
    public function down(): void
    {
        Schema::dropIfExists('stocktake_items');
        Schema::dropIfExists('stocktakes');
    }
};
