<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SmartStoreDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * اختبارات إصلاح شاشة المستخدمين والأدوار وكشف حساب المورد والمشتريات متعددة الأصناف
 */
class SupplierStatementAndRolesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * التحقق من أن GET /api/users و GET /api/employees و GET /api/roles تعمل بدون 500 حتى بدون ملفات موظفين
     */
    public function test_users_employees_and_roles_endpoints_work_safely_with_null_profiles(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, SmartStoreDemoSeeder::class]);

        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        Sanctum::actingAs($owner);

        // 1. جميع المستخدمين في البذرة التجريبية ليس لهم سجل في employee_profiles بعد -> يجب أن يرجع 200 و null بأمان
        $this->getJson('/api/users')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.employee_profile', null);

        $this->getJson('/api/employees')
            ->assertOk()
            ->assertJsonPath('success', true);

        // 2. GET /api/roles يرجع الأدوار الأربعة الأساسية مع صلاحياتها بوضوح
        $rolesRes = $this->getJson('/api/roles')->assertOk();
        $roleNames = collect($rolesRes->json('data.roles'))->pluck('name')->all();
        $this->assertContains('owner', $roleNames);
        $this->assertContains('manager', $roleNames);
        $this->assertContains('accountant', $roleNames);
        $this->assertContains('cashier', $roleNames);
    }

    /**
     * التحقق من إلزام المورد وتعدد الأصناف في المشتريات + كشف حساب المورد + تسجيل دفعة سداد
     */
    public function test_multi_item_purchase_mandatory_supplier_statement_and_payment(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, SmartStoreDemoSeeder::class]);

        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        Sanctum::actingAs($owner);

        $supplier = Supplier::withoutStoreScope()->firstOrFail();
        $initialBalance = (float) $supplier->current_balance;
        $p1 = Product::withoutStoreScope()->where('sku', 'PRD-0001')->firstOrFail();
        $p2 = Product::withoutStoreScope()->where('sku', 'PRD-0005')->firstOrFail();

        // 1. رفض إنشاء أمر شراء بدون supplier_id (422)
        $this->postJson('/api/purchases', [
            'items' => [
                ['product_id' => $p1->id, 'quantity' => 2, 'cost_price' => 2000],
            ],
        ])->assertStatus(422);

        // 2. إنشاء فاتورة شراء متعددة الأصناف (صنفين) بدفع جزئي
        // الصنف 1: 5 * 2000 = 10000 | الصنف 2: 10 * 500 = 5000 | الإجمالي = 15000 | المدفوع = 6000 | المتبقي = 9000
        $purchaseRes = $this->postJson('/api/purchases', [
            'supplier_id' => $supplier->id,
            'paid_amount' => 6000,
            'payment_method' => 'cash',
            'items' => [
                ['product_id' => $p1->id, 'quantity' => 5, 'cost_price' => 2000],
                ['product_id' => $p2->id, 'quantity' => 10, 'cost_price' => 500],
            ],
        ])->assertCreated();

        $purchaseRes
            ->assertJsonPath('data.total_amount', 15000)
            ->assertJsonPath('data.paid_amount', 6000)
            ->assertJsonPath('data.remaining_amount', 9000);

        // 3. جلب كشف حساب المورد والتأكد من الملخص والأصناف داخل الفاتورة
        $statementRes = $this->getJson("/api/suppliers/{$supplier->id}/statement")->assertOk();
        $this->assertEquals(round($initialBalance + 9000, 2), (float) $statementRes->json('data.summary.remaining_balance'));
        $this->assertGreaterThanOrEqual(15000, (float) $statementRes->json('data.summary.total_purchases'));
        $this->assertCount(2, $statementRes->json('data.purchases.0.items'));

        // 4. تسجيل دفعة سداد للمورد بمبلغ 4000 -> يجب خصمها فوراً من المتبقي له
        $payRes = $this->postJson("/api/suppliers/{$supplier->id}/payments", [
            'amount' => 4000,
            'payment_method' => 'cash',
            'notes' => 'سداد جزء من حساب التوريد',
        ])->assertCreated();

        $expectedBalanceAfter = round($initialBalance + 5000, 2);
        $this->assertEquals($expectedBalanceAfter, (float) $payRes->json('data.supplier.current_balance'));
        $this->assertEquals($expectedBalanceAfter, (float) $payRes->json('data.payment.balance_after'));
    }
}
