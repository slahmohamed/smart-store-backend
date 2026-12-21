<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SmartStoreDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * اختبارات معمارية Hybrid Offline-First وحماية موارد السيرفر (HybridOfflineSyncTest)
 * تتحقق من:
 * 1. رفض دفعات المزامنة التي تتجاوز 50 عملية في الطلب الواحد (422).
 * 2. عزل كل فاتورة داخل Transaction مستقلة: حفظ السليمة في synced_uuids وعزل المتعارضة في conflicts دون إلغاء الباقي.
 * 3. منع التكرار عبر local_uuid وإرجاعها كـ already_synced عند الإرسال المتكرر.
 * 4. المزامنة التفاضلية GET /api/sync/delta بتوقيت السيرفر (server_time UTC) وروابط الصور بدون Base64 وحد 100 سجل.
 * 5. إعدادات تدوير السجلات اليومي (daily / 14 days).
 */
class HybridOfflineSyncTest extends TestCase
{
    use RefreshDatabase;

    /**
     * اختبار عزل معاملات المزامنة (synced_uuids + conflicts + already_synced) وحد الـ 50 عملية
     */
    public function test_batch_sync_isolation_conflicts_already_synced_and_max_50_limit(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, SmartStoreDemoSeeder::class]);

        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        Sanctum::actingAs($owner);

        $sugar = Product::withoutStoreScope()->where('sku', 'PRD-0001')->firstOrFail();
        $tea = Product::withoutStoreScope()->where('sku', 'PRD-0005')->firstOrFail();

        // 1. إرسال 51 عملية في طلب واحد -> يجب رفضه برمز 422 لحماية الرام
        $tooManySales = [];
        for ($i = 0; $i < 51; $i++) {
            $tooManySales[] = [
                'local_uuid' => (string) Str::uuid(),
                'items' => [['product_id' => $sugar->id, 'quantity' => 1]],
                'payments' => [['method_type' => 'cash', 'amount' => 2850]],
            ];
        }
        $this->postJson('/api/sync/batch', [
            'device_code' => 'POS01',
            'client_timestamp' => now()->toIso8601String(),
            'sales' => $tooManySales,
        ], ['Accept-Language' => 'ar'])->assertStatus(422);

        // 2. دفعة مختلطة: عميل جديد أوفلاين + فاتورة سليمة + فاتورة متعارضة (كمية أكبر من المخزون)
        $validSaleUuid = (string) Str::uuid();
        $conflictSaleUuid = (string) Str::uuid();
        $offlineCustomerUuid = (string) Str::uuid();

        $batchRes = $this->postJson('/api/sync/batch', [
            'device_code' => 'POS01',
            'client_timestamp' => now()->toIso8601String(),
            'customers' => [[
                'local_uuid' => $offlineCustomerUuid,
                'name_ar' => 'عميل أوفلاين تجريبي',
                'phone' => '0912345670',
            ]],
            'sales' => [
                [
                    'local_uuid' => $validSaleUuid,
                    'customer_uuid' => $offlineCustomerUuid,
                    'items' => [['product_id' => $sugar->id, 'quantity' => 1]],
                    'payments' => [['method_type' => 'cash', 'amount' => 2850]],
                ],
                [
                    'local_uuid' => $conflictSaleUuid,
                    'items' => [['product_id' => $tea->id, 'quantity' => 999]],
                    'payments' => [['method_type' => 'cash', 'amount' => 999 * 850]],
                ],
            ],
        ], ['Accept-Language' => 'ar'])->assertOk();

        // التحقق من حفظ العميل والفاتورة السليمة في synced_uuids وعزل الفاتورة الفاشلة في conflicts فقط
        $syncedUuids = $batchRes->json('data.synced_uuids');
        $conflicts = $batchRes->json('data.conflicts');

        $this->assertContains($offlineCustomerUuid, $syncedUuids);
        $this->assertContains($validSaleUuid, $syncedUuids);
        $this->assertNotContains($conflictSaleUuid, $syncedUuids);
        $this->assertCount(1, $conflicts);
        $this->assertSame($conflictSaleUuid, $conflicts[0]['local_uuid']);
        $this->assertStringContainsString('الكمية المطلوبة غير متوفرة', $conflicts[0]['reason']);
        $this->assertNotEmpty($batchRes->json('data.server_time'));

        // التحقق من حفظ الفاتورة السليمة فعلياً في قاعدة البيانات وعدم إلغائها بسبب الفاتورة المتعارضة
        $this->assertTrue(Sale::withoutStoreScope()->where('local_uuid', $validSaleUuid)->exists());

        // 3. إعادة إرسال نفس local_uuid للفاتورة السليمة -> يجب إرجاعها في already_synced دون تكرار
        $retryRes = $this->postJson('/api/sync/batch', [
            'device_code' => 'POS01',
            'client_timestamp' => now()->toIso8601String(),
            'sales' => [[
                'local_uuid' => $validSaleUuid,
                'items' => [['product_id' => $sugar->id, 'quantity' => 1]],
                'payments' => [['method_type' => 'cash', 'amount' => 2850]],
            ]],
        ], ['Accept-Language' => 'ar'])->assertOk();

        $this->assertContains($validSaleUuid, $retryRes->json('data.already_synced_uuids'));
        $this->assertSame('already_synced', $retryRes->json('data.already_synced.0.status'));
        $this->assertSame(1, Sale::withoutStoreScope()->where('local_uuid', $validSaleUuid)->count());
    }

    /**
     * اختبار المزامنة التفاضلية (GET /api/sync/delta) بتوقيت السيرفر وإعدادات تدوير السجلات
     */
    public function test_delta_sync_server_time_lightweight_json_and_daily_logging_config(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, SmartStoreDemoSeeder::class]);

        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        Sanctum::actingAs($owner);

        // 1. المزامنة الأولية بدون since تُرجع server_time والبيانات الخفيفة مع image_url والأعمدة الصحيحة لـ Drift
        $initial = $this->getJson('/api/sync/delta?limit=100')->assertOk();
        $serverTime = $initial->json('data.server_time');
        $this->assertNotEmpty($serverTime);
        $this->assertSame(100, $initial->json('data.limit'));
        $this->assertNotEmpty($initial->json('data.products'));
        $this->assertArrayHasKey('image_url', $initial->json('data.products.0'));
        $this->assertArrayHasKey('track_expiry', $initial->json('data.products.0'));
        $this->assertNotEmpty($initial->json('data.products.0.uuid'));
        $this->assertNotEmpty($initial->json('data.categories.0.uuid'));
        $this->assertNotEmpty($initial->json('data.product_units.0.uuid'));
        $this->assertNotEmpty($initial->json('data.product_units.0.name_ar'));
        $this->assertNotEmpty($initial->json('data.product_batches.0.uuid'));
        $this->assertNotEmpty($initial->json('data.payment_methods.0.uuid'));
        $this->assertArrayHasKey('is_active', $initial->json('data.payment_methods.0'));

        // التحقق من أن الكاشير يستلم المنتجات والوحدات والدفعات كاملة بدون كشف cost_price
        $cashier = User::withoutStoreScope()->where('email', 'cashier@smartstore.sd')->firstOrFail();
        Sanctum::actingAs($cashier);
        $cashierDelta = $this->getJson('/api/sync/delta?limit=100')->assertOk();
        $this->assertNotEmpty($cashierDelta->json('data.products'));
        $this->assertArrayNotHasKey('cost_price', $cashierDelta->json('data.products.0'));
        $this->assertNotEmpty($cashierDelta->json('data.payment_methods.0.uuid'));

        Sanctum::actingAs($owner);

        // 2. المزامنة التفاضلية مع since مستقبلي تُرجع قوائم فارغة دون سحب غير ضروري
        $futureSince = now()->addMinutes(5)->utc()->toIso8601String();
        $emptyDelta = $this->getJson('/api/sync/delta?since=' . urlencode($futureSince))->assertOk();
        $this->assertCount(0, $emptyDelta->json('data.products'));
        $this->assertCount(0, $emptyDelta->json('data.categories'));
        $this->assertCount(0, $emptyDelta->json('data.customers'));

        // 3. التحقق من تفعيل التدوير اليومي للسجلات بـ 14 يوماً في الإعدادات
        $this->assertSame('daily', config('logging.default'));
        $this->assertSame(14, (int) config('logging.channels.daily.days'));

        // 4. التحقق من مزامنة منتج مُضاف أوفلاين عبر POST /api/sync/batch وعدم تكراره عند إعادة الإرسال
        $offlineProductUuid = (string) \Illuminate\Support\Str::uuid();
        $productBatch = [
            'device_code' => 'POS-OFFLINE-01',
            'client_timestamp' => now()->utc()->toIso8601String(),
            'products' => [
                [
                    'uuid' => $offlineProductUuid,
                    'branch_id' => $owner->branch_id,
                    'name_ar' => 'شاي ممتاز أوفلاين',
                    'name_en' => 'Offline Premium Tea',
                    'barcode' => '6229998887771',
                    'cost_price' => 3000,
                    'sale_price' => 4200,
                    'initial_stock' => 15,
                ],
            ],
        ];

        $firstSync = $this->postJson('/api/sync/batch', $productBatch)->assertOk();
        $this->assertContains($offlineProductUuid, $firstSync->json('data.synced_uuids'));

        $this->assertDatabaseHas('products', [
            'store_id' => $owner->store_id,
            'uuid' => $offlineProductUuid,
            'name_ar' => 'شاي ممتاز أوفلاين',
        ]);

        // إعادة الإرسال بنفس الـ UUID ترجع already_synced بدون تكرار المنتج
        $retrySync = $this->postJson('/api/sync/batch', $productBatch)->assertOk();
        $this->assertContains($offlineProductUuid, $retrySync->json('data.already_synced_uuids'));
    }
}
