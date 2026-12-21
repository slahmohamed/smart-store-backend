<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SmartStoreDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * اختبارات حزمة التحسينات التجارية والمالية الكاملة (Laravel)
 * تغطي: تنبيهات الصلاحية، إلزام العميل في الآجل، العروض التلقائية وصلاحية apply_discount،
 * سجل تغيّر الأسعار، دفتر اليومية، المصروفات التشغيلية، والعملة الصعبة والتضخم.
 */
class CommercialFinancialEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * اختبار تنبيهات الصلاحية (expiring-soon)، وسجل تغير الأسعار، والعروض التلقائية، وإلزام العميل في الآجل
     */
    public function test_expiring_soon_price_history_offers_and_credit_customer_validation(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, SmartStoreDemoSeeder::class]);

        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        Sanctum::actingAs($owner);

        // 1. اختبار GET /api/inventory/expiring-soon (حليب طويل الأجل لديه دفعة تنتهي خلال 20 يوماً <= 60 يوماً)
        $expRes = $this->getJson('/api/inventory/expiring-soon', ['Accept-Language' => 'ar'])->assertOk();
        $this->assertGreaterThanOrEqual(1, $expRes->json('data.count'));
        $this->assertEquals(60, $expRes->json('data.batches.0.alert_before_days'));

        // 2. تعديل سعر منتج وتفعيل عرض -20% -> يسجل تلقائياً في product_price_histories
        $sugar = Product::withoutStoreScope()->where('sku', 'PRD-0001')->firstOrFail();
        $this->putJson('/api/products/' . $sugar->id, [
            'cost_price' => 2200.00,
            'sale_price' => 3000.00,
            'discount_percent' => 20.00,
            'discount_start_date' => now()->subDay()->toDateString(),
            'discount_end_date' => now()->addDays(10)->toDateString(),
            'price_change_reason' => 'تحديث السعر مع عرض موسمي 20%',
        ])->assertOk()
            ->assertJsonPath('data.has_active_discount', true)
            ->assertJsonPath('data.effective_sale_price', 2400);

        $this->assertEquals(1, ProductPriceHistory::withoutStoreScope()->where('product_id', $sugar->id)->count());
        $this->getJson('/api/products/' . $sugar->id . '/price-history')
            ->assertOk()
            ->assertJsonPath('data.0.old_sell_price', 2850)
            ->assertJsonPath('data.0.new_sell_price', 3000);

        // 3. منع البيع الآجل لـ "عميل عام" (422)
        $walkIn = Customer::withoutStoreScope()->where('is_default', true)->firstOrFail();
        $this->postJson('/api/sales', [
            'customer_id' => $walkIn->id,
            'items' => [['product_id' => $sugar->id, 'quantity' => 1]],
            'payments' => [['method_type' => 'credit', 'amount' => 2400]],
        ], ['Accept-Language' => 'ar'])->assertStatus(422);

        // 4. إتمام بيع بالعرض التلقائي (-20%) مع عميل حقيقي مسجل له اسم وهاتف -> يحفظ original_price=3000 و unit_price=2400
        $creditCustomer = Customer::withoutStoreScope()->where('is_default', false)->firstOrFail();
        $saleRes = $this->postJson('/api/sales', [
            'customer_id' => $creditCustomer->id,
            'items' => [['product_id' => $sugar->id, 'quantity' => 2]],
            'payments' => [['method_type' => 'credit', 'amount' => 4800]],
        ], ['Accept-Language' => 'ar'])->assertStatus(201);

        $this->assertEquals(3000.0, (float) $saleRes->json('data.items.0.original_price'));
        $this->assertEquals(2400.0, (float) $saleRes->json('data.items.0.unit_price'));
        $this->assertEquals(1200.0, (float) $saleRes->json('data.items.0.discount_amount'));

        // 5. اختبار منع الكاشير بدون صلاحية apply_discount من منح خصم يدوي
        $cashier = User::withoutStoreScope()->where('email', 'cashier@smartstore.sd')->firstOrFail();
        Sanctum::actingAs($cashier);
        $this->postJson('/api/sales', [
            'discount_type' => 'percentage',
            'discount_value' => 5,
            'items' => [['product_id' => $sugar->id, 'quantity' => 1]],
            'payments' => [['method_type' => 'cash', 'amount' => 2280]],
        ], ['Accept-Language' => 'ar'])->assertStatus(422);
    }

    /**
     * اختبار دفتر اليومية، المصروفات الشهرية الثابتة واليومية، التقييم بالدولار، وصافي الربح بعد التضخم
     */
    public function test_daily_ledger_operating_expenses_and_macro_inflation_metrics(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, SmartStoreDemoSeeder::class]);
        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        Sanctum::actingAs($owner);

        // تسجيل مصروف شهري ثابت (إيجار 300,000 => نصيب اليوم 10,000) + مصروف يومي (إعاشة 2,000)
        $this->postJson('/api/expenses', [
            'expense_type' => Expense::TYPE_FIXED_MONTHLY,
            'category_ar' => 'إيجار ورواتب',
            'title_ar' => 'إيجار المحل الشهري',
            'amount' => 300000,
        ])->assertStatus(201);

        $this->postJson('/api/expenses', [
            'expense_type' => Expense::TYPE_DAILY,
            'category_ar' => 'إعاشة',
            'title_ar' => 'وجبات الموظفين',
            'amount' => 2000,
        ])->assertStatus(201);

        // تحديث إعدادات العملة الصعبة وسعر الصرف والتضخم
        $this->putJson('/api/settings/preferences', [
            'secondary_currency' => 'USD',
            'exchange_rate' => 2500.0,
            'inflation_rate' => 15.0,
            'max_discount_percent' => 12.0,
        ])->assertOk()
            ->assertJsonPath('data.secondary_currency', 'USD')
            ->assertJsonPath('data.exchange_rate', 2500);

        // فحص دفتر اليومية (GET /api/reports/daily-ledger)
        $ledger = $this->getJson('/api/reports/daily-ledger?date=' . now()->toDateString())
            ->assertOk();
        $this->assertGreaterThanOrEqual(1, count($ledger->json('data.entries')));
        $this->assertArrayHasKey('daily_operating_cost', $ledger->json('data.totals'));

        // فحص التقرير المالي (مقابل الدولار + صافي الربح بعد التضخم + مؤشر القوة الشرائية)
        $salesReport = $this->getJson('/api/reports/sales')->assertOk();
        $intel = $salesReport->json('data.financial_intelligence');
        $this->assertEquals('USD', $intel['secondary_currency']);
        $this->assertArrayHasKey('sales_in_secondary_currency', $intel);
        $this->assertArrayHasKey('inventory_in_secondary_currency', $intel);
        $this->assertArrayHasKey('real_net_profit_after_inflation', $intel);
        $this->assertContains($intel['purchasing_power_status'], ['growing', 'eroding', 'stable']);
    }
}
