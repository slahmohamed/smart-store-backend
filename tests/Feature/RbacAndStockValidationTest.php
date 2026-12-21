<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SmartStoreDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * اختبارات نظام الصلاحيات الصارم (RBAC) وإخفاء البيانات المالية ومنع البيع بالسالب
 */
class RbacAndStockValidationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * التحقق من أن الكاشير يُمنع (403) من المسارات غير المصرح له بها، وتُخفى عنه التكلفة والأرباح
     */
    public function test_cashier_rbac_and_sensitive_data_masking(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, SmartStoreDemoSeeder::class]);

        $cashier = User::withoutStoreScope()->where('email', 'cashier@smartstore.sd')->firstOrFail();
        Sanctum::actingAs($cashier);

        // 1. استجابة /api/me تتضمن roles و permissions
        $this->getJson('/api/auth/me', ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'cashier')
            ->assertJsonFragment(['pos.access']);

        // 2. منع الكاشير بـ 403 ورسالة عربية واضحة من جميع المسارات المحظورة
        foreach ([
            ['GET', '/api/users'],
            ['GET', '/api/settings'],
            ['GET', '/api/settings/backups'],
            ['GET', '/api/purchases'],
            ['GET', '/api/suppliers'],
            ['GET', '/api/reports/sales'],
            ['GET', '/api/inventory/movements'],
        ] as [$method, $uri]) {
            $this->json($method, $uri, [], ['Accept-Language' => 'ar'])
                ->assertStatus(403)
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', 'ليس لديك الصلاحية الكافية لتنفيذ هذا الإجراء.');
        }

        // 3. إخفاء cost_price و replacement_price و profit_margin عن الكاشير في ProductResource
        $productsRes = $this->getJson('/api/products', ['Accept-Language' => 'ar'])->assertOk();
        $firstProduct = $productsRes->json('data.0');
        $this->assertArrayHasKey('sale_price', $firstProduct);
        $this->assertArrayNotHasKey('cost_price', $firstProduct);
        $this->assertArrayNotHasKey('replacement_price', $firstProduct);
        $this->assertArrayNotHasKey('profit_margin', $firstProduct);

        // 4. لوحة تحكم الكاشير تعيد مبيعاته اليوم فقط بدون total_profit
        $dashRes = $this->getJson('/api/dashboard', ['Accept-Language' => 'ar'])->assertOk();
        $summary = $dashRes->json('data.summary');
        $this->assertEquals('cashier_own_today', $summary['scope']);
        $this->assertArrayHasKey('total_sales', $summary);
        $this->assertArrayHasKey('invoice_count', $summary);
        $this->assertArrayNotHasKey('total_profit', $summary);
    }

    /**
     * التحقق من منع البيع بالسالب الصارم (422) في SaleService و BatchSyncService
     */
    public function test_strict_no_negative_stock_validation_in_sale_and_batch_sync(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, SmartStoreDemoSeeder::class]);

        $cashier = User::withoutStoreScope()->where('email', 'cashier@smartstore.sd')->firstOrFail();
        Sanctum::actingAs($cashier);

        // منتج شاي ليبتون لديه مخزون 8 وحدات فقط في البيانات التجريبية
        $tea = Product::withoutStoreScope()->where('sku', 'PRD-0005')->firstOrFail();

        // 1. محاولة بيع 99 وحدة عبر POST /api/sales -> يجب الرفض بـ 422 والرسالة العربية المحددة
        $this->postJson('/api/sales', [
            'items' => [
                ['product_id' => $tea->id, 'quantity' => 99],
            ],
            'payments' => [
                ['method_type' => 'cash', 'amount' => 99 * 850],
            ],
        ], ['Accept-Language' => 'ar'])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'الكمية المطلوبة غير متوفرة في المخزون للمنتج: ' . $tea->name_ar);

        // 2. محاولة مزامنة فاتورة أوفلاين بكمية أكبر من المخزون عبر POST /api/sync/batch -> يجب رفضها بـ 422
        $syncRes = $this->postJson('/api/sync/batch', [
            'device_code' => 'POS01',
            'client_timestamp' => now()->toIso8601String(),
            'sales' => [[
                'uuid' => (string) Str::uuid(),
                'items' => [
                    ['product_id' => $tea->id, 'quantity' => 50],
                ],
                'payments' => [
                    ['method_type' => 'cash', 'amount' => 50 * 850],
                ],
            ]],
        ], ['Accept-Language' => 'ar'])->assertOk();

        $this->assertEquals(1, $syncRes->json('data.summary.failed'));
        $this->assertEquals('failed', $syncRes->json('data.results.sales.0.status'));
        $this->assertEquals(422, $syncRes->json('data.results.sales.0.http_status'));
        $this->assertEquals(
            'الكمية المطلوبة غير متوفرة في المخزون للمنتج: ' . $tea->name_ar,
            $syncRes->json('data.results.sales.0.error')
        );
    }
}
