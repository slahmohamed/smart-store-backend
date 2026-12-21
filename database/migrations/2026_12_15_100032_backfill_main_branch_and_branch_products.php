<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ترحيل تلقائي آمن لترحيل البيانات القديمة إلى هيكل تعدد الفروع (Backfill Migration):
 * 1. لكل متجر قائم في جدول stores: يتأكد من وجود فرع رئيسي باسم "الفرع الرئيسي" (is_main = true) أو يُنشئه تلقائياً.
 * 2. يربط جميع السجلات القديمة التي قيمتها branch_id = null في (users, sales, purchases, expenses, stocktakes, product_batches)
 *    بالفرع الرئيسي للمتجر دون مسح أو تعديل أي سجلات مربوطة مسبقاً.
 * 3. يبني أرصدة جدول branch_products لكل فرع ومنتج انطلاقاً من دفعات المخزون الفعلية (product_batches).
 */
return new class extends Migration
{
    /**
     * تنفيذ الترحيل التلقائي للبيانات القائمة بأمان تام
     */
    public function up(): void
    {
        if (!Schema::hasTable('stores') || !Schema::hasTable('branches') || !Schema::hasTable('branch_products')) {
            return;
        }

        $now = now();
        $stores = DB::table('stores')->select(['id'])->get();

        foreach ($stores as $store) {
            $storeId = (int) $store->id;

            // 1. التحقق من وجود الفرع الرئيسي للمتجر أو إنشاؤه تلقائياً
            $mainBranch = DB::table('branches')
                ->where('store_id', $storeId)
                ->where('is_main', true)
                ->first();

            if ($mainBranch === null) {
                $firstBranch = DB::table('branches')
                    ->where('store_id', $storeId)
                    ->orderBy('id')
                    ->first();

                if ($firstBranch !== null) {
                    DB::table('branches')
                        ->where('id', $firstBranch->id)
                        ->update(['is_main' => true, 'updated_at' => $now]);
                    $mainBranchId = (int) $firstBranch->id;
                } else {
                    $mainBranchId = (int) DB::table('branches')->insertGetId([
                        'uuid' => (string) Str::uuid(),
                        'store_id' => $storeId,
                        'code' => 'BR01',
                        'name_ar' => 'الفرع الرئيسي',
                        'name_en' => 'Main Branch',
                        'is_main' => true,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            } else {
                $mainBranchId = (int) $mainBranch->id;
            }

            // 2. ربط السجلات القديمة التي branch_id فيها فارغاً بالفرع الرئيسي للمتجر
            foreach (['users', 'sales', 'purchases', 'expenses', 'stocktakes', 'product_batches'] as $tbl) {
                if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'branch_id')) {
                    DB::table($tbl)
                        ->where('store_id', $storeId)
                        ->whereNull('branch_id')
                        ->update(['branch_id' => $mainBranchId]);
                }
            }

            // 3. ترحيل أرصدة المخزون لكل (فرع + منتج) إلى branch_products اعتماداً على product_batches
            $branches = DB::table('branches')->where('store_id', $storeId)->pluck('id')->all();
            $products = DB::table('products')
                ->select(['id', 'min_stock_level'])
                ->where('store_id', $storeId)
                ->get();

            foreach ($branches as $branchId) {
                $batchSums = DB::table('product_batches')
                    ->selectRaw('product_id, COALESCE(SUM(remaining_quantity), 0) as total_qty')
                    ->where('store_id', $storeId)
                    ->where('branch_id', (int) $branchId)
                    ->where('is_active', true)
                    ->whereNull('deleted_at')
                    ->groupBy('product_id')
                    ->pluck('total_qty', 'product_id');

                foreach ($products as $prod) {
                    $qty = round((float) ($batchSums[$prod->id] ?? 0), 3);
                    DB::table('branch_products')->updateOrInsert(
                        [
                            'branch_id' => (int) $branchId,
                            'product_id' => (int) $prod->id,
                        ],
                        [
                            'store_id' => $storeId,
                            'stock_quantity' => $qty,
                            'min_stock_alert' => (float) ($prod->min_stock_level ?? 0),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]
                    );
                }
            }
        }
    }

    /**
     * لا يتم حذف البيانات عند التراجع للحفاظ على سلامة السجلات التشغيلية
     */
    public function down(): void
    {
        // ترحيل بيانات آمن غير هدام
    }
};
