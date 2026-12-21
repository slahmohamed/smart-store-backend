<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\BranchRequest;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\LandlordPlansAndAdminSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SmartStoreDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * اختبارات نظام تعدد الفروع والتحويل المخزني بين الفروع (MultiBranchAndStockTransferTest)
 * تتحقق من:
 * 1. إدارة الفروع (GET/POST/PUT /api/branches) متاحة للمالك فقط و 403 للكاشير.
 * 2. التحويل المخزني بين الفروع (إرسال -> خصم من الفرع المرسل، استلام -> إضافة للفرع المستلم، إلغاء -> إرجاع).
 * 3. منع الكاشير من الوصول لتحويلات الفروع (403) وعزل مزامنته بفرعه فقط (user->branch_id).
 * 4. قدرة المالك على استعراض "كل الفروع" (X-Branch-Id: all) أو فرع محدد في لوحة التحكم والمزامنة.
 */
class MultiBranchAndStockTransferTest extends TestCase
{
    use RefreshDatabase;

    /**
     * اختبار إنشاء فرع جديد وتحويل بضاعة بين فرعين وعزل صلاحيات الكاشير
     */
    public function test_branch_management_stock_transfer_and_cashier_isolation(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, LandlordPlansAndAdminSeeder::class, SmartStoreDemoSeeder::class]);

        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        $cashier = User::withoutStoreScope()->where('email', 'cashier@smartstore.sd')->firstOrFail();
        $superAdmin = User::withoutStoreScope()->where('is_super_admin', true)->firstOrFail();
        $sugar = Product::withoutStoreScope()->where('sku', 'PRD-0001')->firstOrFail();
        $mainBranch = Branch::withoutStoreScope()->where('store_id', $owner->store_id)->where('is_main', true)->firstOrFail();

        // 1. الكاشير ممنوع من إنشاء فرع أو تقديم طلب فرع أو الوصول لتحويلات المخزون (403)
        Sanctum::actingAs($cashier);
        $this->postJson('/api/branches', ['name_ar' => 'فرع غير مصرح'])->assertStatus(403);
        $this->postJson('/api/branch-requests', ['name_ar' => 'فرع غير مصرح'])->assertStatus(403);
        $this->getJson('/api/stock-transfers')->assertStatus(403);

        // 2. المالك ممنوع من الإنشاء المباشر للفروع (حصراً للمطور العام)، فيرسل طلب فتح فرع جديد عبر /api/branch-requests
        Sanctum::actingAs($owner);
        $this->postJson('/api/branches', [
            'name_ar' => 'فرع أمدرمان',
        ], ['Accept-Language' => 'ar'])
            ->assertStatus(403)
            ->assertJsonPath('platform_managed_branches', true);

        $reqRes = $this->postJson('/api/branch-requests', [
            'name_ar' => 'فرع أمدرمان',
            'name_en' => 'Omdurman Branch',
            'phone' => '0912334455',
            'address_ar' => 'السوق الشعبي أمدرمان',
            'notes' => 'نرغب في فتح فرعنا الثاني',
        ], ['Accept-Language' => 'ar'])->assertCreated();

        $requestId = (int) $reqRes->json('data.id');
        $this->getJson('/api/branch-requests')->assertOk()->assertJsonCount(1, 'data');

        // 2.ب صاحب المنصة (Super Admin) يوافق على الطلب من لوحة /admin فيُنشأ الفرع تلقائياً
        app('auth')->forgetGuards();
        $this->actingAs($superAdmin, 'web')
            ->post("/admin/branch-requests/{$requestId}/approve")
            ->assertRedirect();

        $approvedRequest = BranchRequest::withoutStoreScope()->findOrFail($requestId);
        $this->assertSame(BranchRequest::STATUS_APPROVED, $approvedRequest->status);
        $secondBranchId = (int) $approvedRequest->created_branch_id;
        $this->assertGreaterThan(0, $secondBranchId);

        // المالك يستطيع تعديل بيانات الفرع المعتمد (الهاتف/العنوان)
        app('auth')->forgetGuards();
        Sanctum::actingAs($owner);
        $this->putJson("/api/branches/{$secondBranchId}", [
            'phone' => '0999887766',
        ])->assertOk();

        // 3. إرسال تحويل مخزني بـ 10 وحدات من الفرع الرئيسي إلى فرع أمدرمان
        $stockBeforeMain = (float) $sugar->totalStockForBranch($mainBranch->id);
        $transferRes = $this->postJson('/api/stock-transfers', [
            'from_branch_id' => $mainBranch->id,
            'to_branch_id' => $secondBranchId,
            'notes' => 'توريد بضاعة للفرع الثاني',
            'items' => [
                ['product_id' => $sugar->id, 'quantity' => 10],
            ],
        ], ['Accept-Language' => 'ar'])->assertCreated();

        $transferId = (int) $transferRes->json('data.id');
        $this->assertSame('pending', $transferRes->json('data.status'));

        // التحقق من الخصم الفوري من الفرع الرئيسي وتحديث branch_products
        $this->assertEqualsWithDelta($stockBeforeMain - 10.0, (float) $sugar->totalStockForBranch($mainBranch->id), 0.01);
        $mainBp = BranchProduct::withoutStoreScope()
            ->where('branch_id', $mainBranch->id)
            ->where('product_id', $sugar->id)
            ->firstOrFail();
        $this->assertEqualsWithDelta($stockBeforeMain - 10.0, (float) $mainBp->stock_quantity, 0.01);

        // التحقق من أن الفرع المستلم لم تُضف له الكمية قبل تأكيد الاستلام
        $this->assertEqualsWithDelta(0.0, (float) $sugar->totalStockForBranch($secondBranchId), 0.01);

        // 4. تأكيد الاستلام -> تضاف الـ 10 وحدات إلى فرع أمدرمان وتتحول الحالة إلى received
        $receiveRes = $this->postJson("/api/stock-transfers/{$transferId}/receive")->assertOk();
        $this->assertSame('received', $receiveRes->json('data.status'));
        $this->assertEqualsWithDelta(10.0, (float) $sugar->totalStockForBranch($secondBranchId), 0.01);

        $secondBp = BranchProduct::withoutStoreScope()
            ->where('branch_id', $secondBranchId)
            ->where('product_id', $sugar->id)
            ->firstOrFail();
        $this->assertEqualsWithDelta(10.0, (float) $secondBp->stock_quantity, 0.01);

        // 5. اختبار إلغاء تحويل معلّق -> يستعيد الفرع المرسل الكمية فوراً
        $cancelable = $this->postJson('/api/stock-transfers', [
            'from_branch_id' => $secondBranchId,
            'to_branch_id' => $mainBranch->id,
            'items' => [['product_id' => $sugar->id, 'quantity' => 3]],
        ])->assertCreated();
        $cancelId = (int) $cancelable->json('data.id');
        $this->assertEqualsWithDelta(7.0, (float) $sugar->totalStockForBranch($secondBranchId), 0.01);

        $this->postJson("/api/stock-transfers/{$cancelId}/cancel")->assertOk();
        $this->assertEqualsWithDelta(10.0, (float) $sugar->totalStockForBranch($secondBranchId), 0.01);

        // 6. الكاشير في Delta Sync يرى فرعه المربوط به فقط حتى لو أرسل X-Branch-Id لفرع آخر
        Sanctum::actingAs($cashier);
        $cashierDelta = $this->getJson('/api/sync/delta?limit=100', [
            'X-Branch-Id' => (string) $secondBranchId,
        ])->assertOk();
        $this->assertSame((int) $cashier->branch_id, (int) $cashierDelta->json('data.active_branch_id'));
        $this->assertCount(1, $cashierDelta->json('data.branches'));

        // 7. المالك في وضع "كل الفروع" (X-Branch-Id: all) يستعرض الإجمالي المجمّع بنجاح
        Sanctum::actingAs($owner);
        $allBranchesDash = $this->getJson('/api/dashboard?period=month', [
            'X-Branch-Id' => 'all',
        ])->assertOk();
        $this->assertArrayHasKey('summary', $allBranchesDash->json('data'));
    }
}
