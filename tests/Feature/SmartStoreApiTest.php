<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * اختبارات التكامل الشاملة لواجهات API لتطبيق "المتجر الذكي" (SmartStoreApiTest)
 * تتحقق فعلياً من: المصادقة، LocaleMiddleware (ar/en)، عزل المتاجر، خصم FEFO عبر عدة دفعات،
 * الدفع المختلط، المرتجعات، المشتريات، التقارير وذكاء رأس المال، الإعدادات، والمزامنة المجمعة مع UUID و Clock Skew.
 */
class SmartStoreApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * تهيئة قاعدة البيانات بالصلاحيات والبيانات التجريبية قبل كل اختبار
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /**
     * اختبار تسجيل الدخول وضبط اللغة تلقائياً عبر ترويسة Accept-Language (عربي وإنجليزي)
     */
    public function test_login_and_locale_middleware_switches_language(): void
    {
        // فحص مسار الجاهزية والصحة (GET /api/health) للاستضافة على Wasmer
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('database', 'connected');

        $loginResponse = $this->postJson('/api/auth/login', [
            'login' => 'owner@smartstore.sd',
            'password' => 'Password@123',
            'device_code' => 'POS01',
        ], ['Accept-Language' => 'en']);

        $loginResponse->assertOk()
            ->assertHeader('Content-Language', 'en')
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'owner@smartstore.sd');

        $token = $loginResponse->json('data.token');

        // جلب المنتجات باللغة الإنجليزية
        $enProducts = $this->withToken($token)
            ->withHeader('Accept-Language', 'en')
            ->getJson('/api/products');

        $enProducts->assertOk()
            ->assertHeader('Content-Language', 'en')
            ->assertJsonFragment(['localized_name' => 'Fine White Sugar 2kg']);

        // جلب المنتجات باللغة العربية
        $arProducts = $this->withToken($token)
            ->withHeader('Accept-Language', 'ar')
            ->getJson('/api/products');

        $arProducts->assertOk()
            ->assertHeader('Content-Language', 'ar')
            ->assertJsonFragment(['localized_name' => 'سكر أبيض ناعم 2 كجم']);
    }

    /**
     * اختبار عزل المتاجر الصارم: مستخدم متجر جديد لا يمكنه رؤية منتجات متجر النور
     */
    public function test_multi_tenant_store_isolation_via_api(): void
    {
        $registerResponse = $this->postJson('/api/auth/register', [
            'store_name_ar' => 'سوبر ماركت الأمل',
            'store_name_en' => 'Al-Amal Supermarket',
            'name' => 'خالد عمر',
            'email' => 'owner@alamal.sd',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
        ]);

        $registerResponse->assertCreated();
        $token = $registerResponse->json('data.token');

        // يجب أن يرى المتجر الجديد 0 منتجات (لا يرى منتجات سوبر ماركت النور الخمسة)
        $this->withToken($token)
            ->getJson('/api/products')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    /**
     * اختبار نقطة البيع: خصم FEFO عبر دفعتين (استهلاك الأقرب انتهاءً أولاً) + دفع مختلط + stock_before/after + مرتجع
     */
    public function test_pos_sale_fefo_deduction_mixed_payment_and_return(): void
    {
        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        Sanctum::actingAs($owner);

        // الحليب له دفعتان: MLK-2026-A (40 متبقية وتنتهي بعد 20 يوم) و MLK-2026-B (160 متبقية وتنتهي بعد 5 أشهر)
        $milk = Product::withoutStoreScope()->where('sku', 'PRD-0004')->firstOrFail();
        $batchA = ProductBatch::withoutStoreScope()->where('batch_number', 'MLK-2026-A')->firstOrFail();
        $batchB = ProductBatch::withoutStoreScope()->where('batch_number', 'MLK-2026-B')->firstOrFail();

        // بيع 45 علبة: يجب أن يستهلك كل 40 من الدفعة A (الأقرب انتهاءً) ثم 5 من الدفعة B
        $saleResponse = $this->postJson('/api/sales', [
            'items' => [
                ['product_id' => $milk->id, 'quantity' => 45, 'unit_price' => 1200],
            ],
            'payments' => [
                ['method_type' => 'cash', 'amount' => 30000],
                ['method_type' => 'bank_transfer', 'amount' => 24000, 'reference_number' => 'BNK-TEST-01'],
            ],
        ]);

        $saleResponse->assertCreated()
            ->assertJsonPath('data.total_amount', 54000)
            ->assertJsonPath('data.payment_status', 'paid');

        // التحقق من خصم FEFO بدقة
        $this->assertEquals(0.0, (float) $batchA->fresh()->remaining_quantity);
        $this->assertEquals(155.0, (float) $batchB->fresh()->remaining_quantity);

        // التحقق من تسجيل stock_before و stock_after في حركات المخزون
        $saleId = $saleResponse->json('data.id');
        $movements = StockMovement::withoutStoreScope()
            ->where('reference_type', Sale::class)
            ->where('reference_id', $saleId)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $movements);
        $this->assertEquals(200.00, (float) $movements[0]->stock_before);
        $this->assertEquals(160.00, (float) $movements[0]->stock_after);
        $this->assertEquals(160.00, (float) $movements[1]->stock_before);
        $this->assertEquals(155.00, (float) $movements[1]->stock_after);

        // اختبار مرتجع مبيعات جزئي (5 علب) وإعادتها للمخزون
        $saleItemId = $saleResponse->json('data.items.0.id');
        $this->postJson("/api/sales/{$saleId}/returns", [
            'refund_method' => 'cash',
            'restock_inventory' => true,
            'reason' => 'تغيير رغبة العميل',
            'items' => [
                ['sale_item_id' => $saleItemId, 'quantity' => 5],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.total_amount', 6000);

        $this->assertEquals(5.0, (float) $batchA->fresh()->remaining_quantity);
    }

    /**
     * اختبار المشتريات والتقارير ومركز ذكاء رأس المال وإعدادات المتجر (timezone و country) والنسخ الاحتياطي
     */
    public function test_purchases_reports_capital_intelligence_and_settings(): void
    {
        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        Sanctum::actingAs($owner);

        $product = Product::withoutStoreScope()->where('sku', 'PRD-0005')->firstOrFail();
        $supplier = Supplier::withoutStoreScope()->firstOrFail();

        // إنشاء فاتورة شراء جديدة
        $this->postJson('/api/purchases', [
            'supplier_id' => $supplier->id,
            'paid_amount' => 12400,
            'payment_method' => 'cash',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 20,
                    'cost_price' => 620,
                    'replacement_price' => 720,
                    'batch_number' => 'TEA-2026-NEW',
                    'expiry_date' => now()->addYear()->toDateString(),
                ],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.total_amount', 12400);

        // اختبار لوحة التحكم وتقرير المبيعات ومركز ذكاء رأس المال
        $this->getJson('/api/dashboard?period=week')->assertOk()->assertJsonPath('success', true);
        $this->getJson('/api/reports/sales')->assertOk()->assertJsonPath('success', true);
        $this->getJson('/api/reports/capital-intelligence')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'current_capital',
                    'historical_inventory_value',
                    'replacement_inventory_value',
                    'realized_profit',
                    'unrealized_profit',
                    'capital_preservation_ratio',
                    'health_status',
                ],
            ]);

        // اختبار تحديث إعدادات المتجر (timezone و country) وإنشاء نسخة احتياطية
        $this->putJson('/api/settings/preferences', [
            'country' => 'السودان',
            'timezone' => 'Africa/Khartoum',
            'dark_mode' => true,
        ])->assertOk()
            ->assertJsonPath('data.timezone', 'Africa/Khartoum')
            ->assertJsonPath('data.country', 'السودان')
            ->assertJsonPath('data.dark_mode', true);

        $this->postJson('/api/settings/backups')->assertCreated();
    }

    /**
     * اختبار المزامنة الأوفلاين المجمعة (POST /api/sync/batch):
     * منع التكرار بالـ UUID (Idempotency) + كشف انحراف ساعة الهاتف (Clock Skew) وتوثيقه في AuditLog
     */
    public function test_batch_sync_prevents_uuid_duplicates_and_detects_clock_skew(): void
    {
        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        Sanctum::actingAs($owner);

        $sugar = Product::withoutStoreScope()->where('sku', 'PRD-0001')->firstOrFail();
        $offlineSaleUuid = (string) Str::uuid();

        // إرسال توقيت هاتف منحرف بساعتين عن الخادم لاختبار Clock Skew Detection
        $skewedTimestamp = now()->subHours(2)->toIso8601String();

        $payload = [
            'device_code' => 'POS01',
            'platform' => 'android',
            'client_timestamp' => $skewedTimestamp,
            'sales' => [
                [
                    'uuid' => $offlineSaleUuid,
                    'invoice_number' => 'BR01-POS01-OFF001',
                    'sequence_number' => 10,
                    'client_created_at' => $skewedTimestamp,
                    'items' => [
                        ['product_id' => $sugar->id, 'quantity' => 2, 'unit_price' => 2850],
                    ],
                    'payments' => [
                        ['method_type' => 'cash', 'amount' => 5700],
                    ],
                ],
            ],
        ];

        // الإرسال الأول: يجب أن تتم المزامنة + اكتشاف انحراف الساعة وتسجيله في سجل التدقيق
        $firstSync = $this->postJson('/api/sync/batch', $payload);
        $firstSync->assertOk()
            ->assertJsonPath('data.clock_skew_detected', true)
            ->assertJsonPath('data.summary.synced', 1)
            ->assertJsonPath('data.results.sales.0.status', 'synced');

        $this->assertTrue(
            AuditLog::withoutStoreScope()->where('action', 'sync_clock_drift')->exists()
        );

        // الإرسال الثاني لنفس الـ UUID: يجب تجاهله كـ duplicate_skipped دون خصم المخزون مرتين
        $secondSync = $this->postJson('/api/sync/batch', $payload);
        $secondSync->assertOk()
            ->assertJsonPath('data.summary.synced', 0)
            ->assertJsonPath('data.summary.duplicate_skipped', 1)
            ->assertJsonPath('data.results.sales.0.status', 'duplicate_skipped');

        // اختبار سحب التحديثات التزايدي (GET /api/sync/pull)
        $this->getJson('/api/sync/pull')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'server_timestamp',
                    'store_setting',
                    'products',
                    'product_units',
                    'product_batches',
                ],
            ]);
    }
}
