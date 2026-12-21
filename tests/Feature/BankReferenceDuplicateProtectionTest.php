<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SmartStoreDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * اختبارات حماية رقم عملية بنكك (التحويل البنكي) من التكرار والاحتيال (BankReferenceDuplicateProtectionTest)
 * تتحقق من:
 * 1. إلزام رقم عملية بنكك (4 خانات فأكثر) عند الدفع بالتحويل البنكي.
 * 2. قبول الرقم في الفاتورة الأولى ومنع إعادة استخدامه في فاتورة ثانية حتى مع مسافات أو أرقام عربية (٠١٢٣).
 * 3. مسار الفحص السريع GET /api/sales/check-reference وتوثيق المحاولة في AuditLog.
 * 4. رفض الرقم المكرر في المزامنة الأوفلاين (POST /api/sync/batch) وعزله في conflicts.
 */
class BankReferenceDuplicateProtectionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * اختبار المنع الصارم لتكرار رقم عملية بنكك (أونلاين + أرقام عربية + فحص سريع + مزامنة أوفلاين)
     */
    public function test_bankak_duplicate_reference_is_blocked_online_and_offline(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, SmartStoreDemoSeeder::class]);

        $cashier = User::withoutStoreScope()->where('email', 'cashier@smartstore.sd')->firstOrFail();
        $sugar = Product::withoutStoreScope()->where('sku', 'PRD-0001')->firstOrFail();
        Sanctum::actingAs($cashier);

        // 1. الدفع بـ bank_transfer بدون رقم عملية -> يجب رفضه برمز 422
        $this->postJson('/api/sales', [
            'items' => [['product_id' => $sugar->id, 'quantity' => 1]],
            'payments' => [['method_type' => 'bank_transfer', 'amount' => 2850]],
        ], ['Accept-Language' => 'ar'])->assertStatus(422);

        // 2. إتمام أول فاتورة برقم عملية بنكك سليم
        $firstSale = $this->postJson('/api/sales', [
            'items' => [['product_id' => $sugar->id, 'quantity' => 1]],
            'payments' => [[
                'method_type' => 'bank_transfer',
                'amount' => 2850,
                'reference_number' => 'BNK-987654321',
            ]],
        ], ['Accept-Language' => 'ar'])->assertCreated();

        $firstInvoiceNo = $firstSale->json('data.invoice_number');
        $this->assertNotEmpty($firstInvoiceNo);

        // 3. مسار الفحص السريع يكتشف التكرار حتى مع الأرقام العربية والمسافات
        $checkRes = $this->getJson(
            '/api/sales/check-reference?reference=' . urlencode('BNK ٩٨٧٦٥٤٣٢١'),
            ['Accept-Language' => 'ar']
        )->assertOk();

        $this->assertTrue($checkRes->json('data.is_duplicate'));
        $this->assertSame($firstInvoiceNo, $checkRes->json('data.invoice_number'));
        $this->assertStringContainsString('مكرر وتم التعامل معه مسبقاً', (string) $checkRes->json('data.message'));

        // 4. محاولة إنشاء فاتورة ثانية بنفس الرقم (مع مسافات وأرقام عربية) -> يجب منعها برمز 422
        $duplicateSale = $this->postJson('/api/sales', [
            'items' => [['product_id' => $sugar->id, 'quantity' => 1]],
            'payments' => [[
                'method_type' => 'bank_transfer',
                'amount' => 2850,
                'reference_number' => ' bnk-٩٨٧٦٥٤٣٢١ ',
            ]],
        ], ['Accept-Language' => 'ar'])->assertStatus(422);

        $this->assertStringContainsString('مكرر وتم التعامل معه مسبقاً', (string) $duplicateSale->json('message'));

        // 5. محاولة إرسال نفس الرقم عبر المزامنة الأوفلاين (batch) -> يُعزل في conflicts ولا يُحفظ
        $batchUuid = (string) Str::uuid();
        $batchRes = $this->postJson('/api/sync/batch', [
            'device_code' => 'POS01',
            'client_timestamp' => now()->toIso8601String(),
            'sales' => [[
                'local_uuid' => $batchUuid,
                'items' => [['product_id' => $sugar->id, 'quantity' => 1]],
                'payments' => [[
                    'method_type' => 'bank_transfer',
                    'amount' => 2850,
                    'reference_number' => 'BNK987654321',
                ]],
            ]],
        ], ['Accept-Language' => 'ar'])->assertOk();

        $this->assertCount(1, $batchRes->json('data.conflicts'));
        $this->assertSame($batchUuid, $batchRes->json('data.conflicts.0.local_uuid'));
        $this->assertStringContainsString('مكرر وتم التعامل معه مسبقاً', (string) $batchRes->json('data.conflicts.0.reason'));

        // 6. التحقق من توثيق محاولات التكرار في سجل التدقيق AuditLog + وجود الرقم في Delta Sync
        $this->assertTrue(
            AuditLog::withoutStoreScope()->where('action', 'duplicate_bank_reference_blocked')->exists()
        );

        $delta = $this->getJson('/api/sync/delta?limit=100')->assertOk();
        $recentRefs = collect($delta->json('data.recent_bank_references'));
        $this->assertTrue($recentRefs->contains('normalized_reference', 'BNK987654321'));
    }
}
