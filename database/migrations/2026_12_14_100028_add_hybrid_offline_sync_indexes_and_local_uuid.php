<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ترحيل فهارس الأداء العالي ومعرّف المزامنة المحلي (local_uuid) لحماية الهارد ديسك والرام
 * يضيف عمود local_uuid لجدول المبيعات والمصروفات والعملاء (مع ربطه بالـ uuid القائم)
 * وينشئ الفهارس المركّبة التالية (بعد التحقق من عدم وجودها مسبقاً لتوافق SQLite و MySQL):
 * - products: (store_id, updated_at) و (store_id, barcode)
 * - sales: (store_id, created_at) وفهرس فريد (store_id, local_uuid)
 * - customers: (store_id, updated_at) وفهرس فريد (store_id, local_uuid)
 * - expenses: (store_id, created_at) وفهرس فريد (store_id, local_uuid)
 */
return new class extends Migration
{
    /**
     * دالة مساعدة للتحقق من وجود فهرس معيّن على جدول قبل إضافته (تعمل على SQLite و MySQL)
     *
     * @param string $table اسم الجدول
     * @param list<string> $columns الأعمدة المراد فهرستها
     * @param bool $unique هل الفهرس فريد
     * @return bool
     */
    private function indexExists(string $table, array $columns, bool $unique = false): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            $idxCols = $index['columns'] ?? [];
            $isUnique = (bool) ($index['unique'] ?? false);
            if ($idxCols === $columns && (!$unique || $isUnique)) {
                return true;
            }
        }

        return false;
    }

    /**
     * تنفيذ الترحيل وإضافة الأعمدة والفهارس المركّبة
     */
    public function up(): void
    {
        // 1. إضافة عمود local_uuid لجدول المبيعات والمصروفات والعملاء ومزامنته مع uuid الحالي
        foreach (['sales', 'expenses', 'customers'] as $tableName) {
            if (!Schema::hasColumn($tableName, 'local_uuid')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->string('local_uuid', 36)->nullable()->after('uuid');
                });

                DB::table($tableName)
                    ->whereNull('local_uuid')
                    ->update(['local_uuid' => DB::raw('uuid')]);
            }
        }

        // 2. فهارس جدول products: (store_id, updated_at) و (store_id, barcode)
        if (!$this->indexExists('products', ['store_id', 'updated_at'])) {
            Schema::table('products', function (Blueprint $table): void {
                $table->index(['store_id', 'updated_at'], 'idx_products_store_updated_at');
            });
        }
        if (!$this->indexExists('products', ['store_id', 'barcode'])) {
            Schema::table('products', function (Blueprint $table): void {
                $table->index(['store_id', 'barcode'], 'idx_products_store_barcode');
            });
        }

        // 3. فهارس جدول sales: (store_id, created_at) وفهرس فريد (store_id, local_uuid)
        if (!$this->indexExists('sales', ['store_id', 'created_at'])) {
            Schema::table('sales', function (Blueprint $table): void {
                $table->index(['store_id', 'created_at'], 'idx_sales_store_created_at');
            });
        }
        if (!$this->indexExists('sales', ['store_id', 'local_uuid'], true)) {
            Schema::table('sales', function (Blueprint $table): void {
                $table->unique(['store_id', 'local_uuid'], 'uq_sales_store_local_uuid');
            });
        }

        // 4. فهارس جدول customers: (store_id, updated_at) وفهرس فريد (store_id, local_uuid)
        if (!$this->indexExists('customers', ['store_id', 'updated_at'])) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->index(['store_id', 'updated_at'], 'idx_customers_store_updated_at');
            });
        }
        if (!$this->indexExists('customers', ['store_id', 'local_uuid'], true)) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->unique(['store_id', 'local_uuid'], 'uq_customers_store_local_uuid');
            });
        }

        // 5. فهارس جدول expenses: (store_id, created_at) وفهرس فريد (store_id, local_uuid)
        if (!$this->indexExists('expenses', ['store_id', 'created_at'])) {
            Schema::table('expenses', function (Blueprint $table): void {
                $table->index(['store_id', 'created_at'], 'idx_expenses_store_created_at');
            });
        }
        if (!$this->indexExists('expenses', ['store_id', 'local_uuid'], true)) {
            Schema::table('expenses', function (Blueprint $table): void {
                $table->unique(['store_id', 'local_uuid'], 'uq_expenses_store_local_uuid');
            });
        }
    }

    /**
     * التراجع الآمن عن الفهارس المضافة
     */
    public function down(): void
    {
        $dropMap = [
            'products' => ['idx_products_store_updated_at', 'idx_products_store_barcode'],
            'sales' => ['idx_sales_store_created_at', 'uq_sales_store_local_uuid'],
            'customers' => ['idx_customers_store_updated_at', 'uq_customers_store_local_uuid'],
            'expenses' => ['idx_expenses_store_created_at', 'uq_expenses_store_local_uuid'],
        ];

        foreach ($dropMap as $tableName => $indexNames) {
            $existing = array_column(Schema::getIndexes($tableName), 'name');
            Schema::table($tableName, function (Blueprint $table) use ($indexNames, $existing): void {
                foreach ($indexNames as $name) {
                    if (in_array($name, $existing, true)) {
                        if (str_starts_with($name, 'uq_')) {
                            $table->dropUnique($name);
                        } else {
                            $table->dropIndex($name);
                        }
                    }
                }
            });
        }
    }
};
