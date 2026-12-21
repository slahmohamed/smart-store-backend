<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ترحيل إضافة عمود وفهرس فريد لمنع تكرار رقم عملية التحويل البنكي (بنكك) داخل نفس المتجر
 * الفهرس المركب (store_id, normalized_reference_number) يعمل بزمن O(log N) أقل من 1 مللي ثانية
 * ولا يرهق قاعدة البيانات أو الرام، مع السماح بقيم NULL للمدفوعات النقدية والآجلة.
 */
return new class extends Migration
{
    /**
     * تنفيذ الترحيل وإضافة العمود والفهرس الفريد وتطبيع الأرقام السابقة إن وجدت
     */
    public function up(): void
    {
        if (!Schema::hasColumn('sale_payments', 'normalized_reference_number')) {
            Schema::table('sale_payments', function (Blueprint $table): void {
                $table->string('normalized_reference_number', 100)
                    ->nullable()
                    ->after('reference_number');
            });
        }

        // تطبيع أرقام عمليات التحويل البنكي السابقة مع تفادي أي تعارض مع سجلات قديمة مكررة
        $seen = [];
        $rows = DB::table('sale_payments')
            ->select(['id', 'store_id', 'method_type', 'reference_number'])
            ->where('method_type', 'bank_transfer')
            ->whereNotNull('reference_number')
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            $normalized = self::normalizeReference((string) $row->reference_number);
            if ($normalized === null) {
                continue;
            }
            $compositeKey = $row->store_id . '|' . $normalized;
            if (isset($seen[$compositeKey])) {
                continue;
            }
            $seen[$compositeKey] = true;
            DB::table('sale_payments')
                ->where('id', $row->id)
                ->update(['normalized_reference_number' => $normalized]);
        }

        Schema::table('sale_payments', function (Blueprint $table): void {
            $table->unique(
                ['store_id', 'normalized_reference_number'],
                'sale_payments_store_norm_ref_unique'
            );
        });
    }

    /**
     * التراجع عن الترحيل وحذف الفهرس والعمود
     */
    public function down(): void
    {
        Schema::table('sale_payments', function (Blueprint $table): void {
            $table->dropUnique('sale_payments_store_norm_ref_unique');
            $table->dropColumn('normalized_reference_number');
        });
    }

    /**
     * دالة مساعدة لتطبيع رقم الإشعار البنكي (تحويل الأرقام العربية وإزالة المسافات والرموز)
     */
    private static function normalizeReference(string $raw): ?string
    {
        $converted = strtr($raw, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
        $cleaned = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', trim($converted)));

        return $cleaned !== '' ? substr($cleaned, 0, 100) : null;
    }
};
