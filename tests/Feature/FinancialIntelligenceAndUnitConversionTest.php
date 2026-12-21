<?php

namespace Tests\Feature;

use App\Jobs\GenerateDailyLiquiditySummaryJob;
use App\Models\FinancialAlert;
use App\Models\Product;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\LandlordPlansAndAdminSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SmartStoreDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * اختبارات منظومة الذكاء المالي الاستباقي وفك الوحدات التلقائي (FinancialIntelligenceAndUnitConversionTest)
 * تتحقق من:
 * 1. فك الوحدات التلقائي في المشتريات (1 كرتونة × 40 حبة بسعر 25,000 جنيه سوداني = +40 حبة وتكلفة استبدال 625 جنيه سوداني).
 * 2. إطلاق تنبيه تآكل رأس المال (capital_erosion) وهامش الربح الحرج (margin_compression) تلقائياً بعملة جنيه سوداني.
 * 3. فصل الربح الحقيقي القابل للصرف عن احتياطي حماية رأس المال (Dynamic Profit Splitting) بعد البيع.
 * 4. توزيع السيولة اليومية (Liquidity Guide + GenerateDailyLiquiditySummaryJob).
 * 5. حماية الصلاحيات (403 للكاشير) وتعليم التنبيه كمقروء وإغلاق تنبيه الهامش الحرج عند تعديل السعر.
 */
class FinancialIntelligenceAndUnitConversionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * اختبار دورة فك الوحدات التلقائي ومحركات الذكاء المالي الأربعة بالكامل
     */
    public function test_unit_conversion_and_financial_intelligence_engines(): void
    {
        $this->seed([
            RolesAndPermissionsSeeder::class,
            LandlordPlansAndAdminSeeder::class,
            SmartStoreDemoSeeder::class,
        ]);

        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        $cashier = User::withoutStoreScope()->where('email', 'cashier@smartstore.sd')->firstOrFail();
        $supplier = Supplier::withoutStoreScope()->where('store_id', $owner->store_id)->firstOrFail();

        // 1. الكاشير ممنوع من الوصول لمنظومة الذكاء المالي (403)
        Sanctum::actingAs($cashier);
        $this->getJson('/api/financial-intelligence/dashboard')->assertStatus(403);

        // 2. المالك يُنشئ منتجاً بوحدة شراء "كرتونة" ووحدة بيع "حبة" ومعامل تحويل 40 حبة وتكلفة 400 وبيع 600 جنيه سوداني
        Sanctum::actingAs($owner);
        $prodRes = $this->postJson('/api/products', [
            'name_ar' => 'بسكويت شاي فاخر',
            'base_unit_ar' => 'حبة',
            'purchase_unit' => 'كرتونة',
            'sell_unit' => 'حبة',
            'conversion_factor' => 40,
            'cost_price' => 400,
            'sale_price' => 600,
            'initial_stock' => 10,
        ])->assertCreated();

        $productId = (int) $prodRes->json('data.id');
        $this->assertSame('كرتونة', $prodRes->json('data.purchase_unit'));
        $this->assertSame('حبة', $prodRes->json('data.sell_unit'));
        $this->assertEqualsWithDelta(40.0, (float) $prodRes->json('data.conversion_factor'), 0.01);

        // 3. المالك يُدخل فاتورة شراء بـ 1 كرتونة بسعر 25,000 جنيه سوداني (40 حبة -> تكلفة الحبة الجديدة 625 جنيه سوداني!)
        $this->postJson('/api/purchases', [
            'supplier_id' => $supplier->id,
            'paid_amount' => 25000,
            'payment_method' => 'cash',
            'items' => [
                [
                    'product_id' => $productId,
                    'quantity' => 1,
                    'use_purchase_unit' => true,
                    'cost_price' => 25000,
                ],
            ],
        ])->assertCreated();

        // التحقق من فك الوحدات (+40 حبة ليصبح المخزون 50 حبة) وتحديث replacement_cost إلى 625 جنيه سوداني
        $product = Product::withoutStoreScope()->findOrFail($productId);
        $this->assertEqualsWithDelta(625.0, (float) $product->replacement_cost, 0.01);
        $this->assertEqualsWithDelta(50.0, (float) $product->totalStockForBranch((int) $owner->branch_id), 0.01);

        // التحقق من إطلاق تنبيه تآكل رأس المال وتنبيه هامش الربح الحرج تلقائياً بعملة "جنيه سوداني"
        $erosionAlert = FinancialAlert::withoutStoreScope()
            ->where('product_id', $productId)
            ->where('type', FinancialAlert::TYPE_CAPITAL_EROSION)
            ->first();
        $this->assertNotNull($erosionAlert);
        $this->assertStringContainsString('جنيه سوداني', $erosionAlert->message);

        $marginAlert = FinancialAlert::withoutStoreScope()
            ->where('product_id', $productId)
            ->where('type', FinancialAlert::TYPE_MARGIN_COMPRESSION)
            ->first();
        $this->assertNotNull($marginAlert);
        $this->assertSame(FinancialAlert::SEVERITY_CRITICAL, $marginAlert->severity);

        // 4. قراءة اللوحة قبل البيع ثم تنفيذ عملية بيع لـ 2 حبة (بالتكلفة الأصلية للدفعة الأولى 400 وتكلفة استبدال 625)
        $beforeDash = $this->getJson('/api/financial-intelligence/dashboard?period=today')->assertOk()->json('data.profit_splitting');

        $this->postJson('/api/sales', [
            'items' => [
                ['product_id' => $productId, 'quantity' => 2],
            ],
            'payments' => [
                ['method_type' => 'cash', 'amount' => 1200],
            ],
        ])->assertCreated();

        // التحقق من تثبيت cost_price_at_sale (400) و replacement_cost_at_sale (625) في sale_items
        $saleItem = SaleItem::withoutStoreScope()->where('product_id', $productId)->latest('id')->firstOrFail();
        $this->assertEqualsWithDelta(400.0, (float) $saleItem->cost_price_at_sale, 0.01);
        $this->assertEqualsWithDelta(625.0, (float) $saleItem->replacement_cost_at_sale, 0.01);

        // 5. تشغيل Job السيولة اليومي واستدعاء GET /api/financial-intelligence/dashboard والتحقق من الفارق الحسابي الدقيق
        (new GenerateDailyLiquiditySummaryJob((int) $owner->store_id, (int) $owner->branch_id))->handle(
            app(\App\Services\FinancialIntelligenceService::class)
        );

        $dash = $this->getJson('/api/financial-intelligence/dashboard?period=today')->assertOk();
        $afterDash = $dash->json('data.profit_splitting');
        $this->assertSame('جنيه سوداني', $dash->json('data.currency'));
        // الفارق الناتج عن بيع الحبتين: مبيعات +1200، ربح دفتري +400، احتياطي تضخم +450 -> أثر على الربح الحقيقي = -50 جنيه سوداني
        $this->assertEqualsWithDelta(1200.0, (float) $afterDash['total_sales'] - (float) $beforeDash['total_sales'], 0.01);
        $this->assertEqualsWithDelta(400.0, (float) $afterDash['book_profit'] - (float) $beforeDash['book_profit'], 0.01);
        $this->assertEqualsWithDelta(450.0, (float) $afterDash['capital_protection_reserve'] - (float) $beforeDash['capital_protection_reserve'], 0.01);
        $this->assertEqualsWithDelta(-50.0, (float) $afterDash['real_spendable_profit'] - (float) $beforeDash['real_spendable_profit'], 0.01);
        $this->assertGreaterThanOrEqual(2, (int) $dash->json('data.unread_alerts_count'));

        // 6. تعليم التنبيه كمقروء عبر PATCH /api/financial-intelligence/alerts/{id}/read
        $this->patchJson("/api/financial-intelligence/alerts/{$erosionAlert->id}/read")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        // 7. تعديل السعر سريعاً إلى 800 جنيه سوداني -> يُغلق تنبيه الهامش الحرج تلقائياً
        $this->patchJson("/api/products/{$productId}/quick-price", [
            'new_sell_price' => 800,
            'reason' => 'حماية رأس المال',
        ])->assertOk();

        $this->assertTrue((bool) $marginAlert->fresh()->is_read);
    }
}
