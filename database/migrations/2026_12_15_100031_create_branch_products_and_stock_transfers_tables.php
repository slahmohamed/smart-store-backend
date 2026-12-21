<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ترحيل إضافي آمن (Additive Migration) لنظام تعدد الفروع والتحويل المخزني بين الفروع:
 * - لا يحذف أي جدول ولا يمسح أي بيانات حالية (منتجات، فواتير، مستخدمين).
 * - يتحقق من وجود جدول branches وعمود branch_id في الجداول التشغيلية (users, sales, purchases, expenses, stocktakes).
 * - يُنشئ جدول branch_products لتتبع رصيد وسعر وحد التنبيه لكل منتج داخل كل فرع على حدة مع فهرس فريد (branch_id, product_id).
 * - يُنشئ جدولي stock_transfers و stock_transfer_items لإدارة تحويل البضاعة بين الفروع (إرسال / استلام / إلغاء).
 */
return new class extends Migration
{
    /**
     * تنفيذ الترحيل الإضافي الآمن دون المساس بأي بيانات قائمة
     */
    public function up(): void
    {
        // 1. التأكد من وجود جدول الفروع branches (في حال لم يكن موجوداً مسبقاً)
        if (!Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $table): void {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->string('code', 20)->default('BR01');
                $table->string('name_ar', 120);
                $table->string('name_en', 120)->nullable();
                $table->string('phone', 30)->nullable();
                $table->string('address_ar', 255)->nullable();
                $table->string('address_en', 255)->nullable();
                $table->boolean('is_main')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        // 2. التأكد من وجود عمود branch_id (nullable بمفتاح أجنبي) في جميع الجداول التشغيلية
        foreach (['users', 'sales', 'purchases', 'expenses', 'stocktakes'] as $tableName) {
            if (Schema::hasTable($tableName) && !Schema::hasColumn($tableName, 'branch_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->foreignId('branch_id')->nullable()->after('store_id')->constrained('branches')->nullOnDelete();
                });
            }
        }

        // 3. إنشاء جدول مخزون المنتجات لكل فرع (branch_products) مع فهرس فريد (branch_id, product_id)
        if (!Schema::hasTable('branch_products')) {
            Schema::create('branch_products', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->decimal('stock_quantity', 15, 3)->default(0);
                $table->decimal('custom_sell_price', 15, 2)->nullable();
                $table->decimal('min_stock_alert', 15, 3)->default(0);
                $table->timestamps();

                $table->unique(['branch_id', 'product_id'], 'uq_branch_products_branch_product');
                $table->index(['store_id', 'branch_id'], 'idx_branch_products_store_branch');
            });
        }

        // 4. إنشاء جدول أوامر التحويل المخزني بين الفروع (stock_transfers)
        if (!Schema::hasTable('stock_transfers')) {
            Schema::create('stock_transfers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->foreignId('from_branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('to_branch_id')->constrained('branches')->cascadeOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 20)->default('pending'); // pending | received | cancelled
                $table->text('notes')->nullable();
                $table->timestamp('received_at')->nullable();
                $table->timestamps();

                $table->index(['store_id', 'status', 'created_at'], 'idx_stock_transfers_store_status');
                $table->index(['store_id', 'from_branch_id'], 'idx_stock_transfers_from_branch');
                $table->index(['store_id', 'to_branch_id'], 'idx_stock_transfers_to_branch');
            });
        }

        // 5. إنشاء جدول بنود التحويل المخزني (stock_transfer_items)
        if (!Schema::hasTable('stock_transfer_items')) {
            Schema::create('stock_transfer_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->foreignId('transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->decimal('quantity', 15, 3);
                $table->decimal('unit_cost', 15, 2)->default(0);
                $table->timestamps();

                $table->index(['transfer_id', 'product_id'], 'idx_stock_transfer_items_transfer_product');
            });
        }
    }

    /**
     * التراجع الآمن عن الجداول الجديدة فقط دون المساس بالبيانات القديمة
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('branch_products');
    }
};
