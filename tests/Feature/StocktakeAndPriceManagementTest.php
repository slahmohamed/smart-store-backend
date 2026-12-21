<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductPriceHistory;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SmartStoreDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * اختبارات وحدتي جرد المخزون والتعديل السريع والجماعي للأسعار مع صلاحيات المالك/المدير فقط
 */
class StocktakeAndPriceManagementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * اختبار دورة جرد المخزون بالكامل: بدء الجلسة، تسجيل العجز والفائض، الاعتماد، وحظر الكاشير (403)
     */
    public function test_stocktake_lifecycle_approval_and_cashier_403_block(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, SmartStoreDemoSeeder::class]);

        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        $cashier = User::withoutStoreScope()->where('email', 'cashier@smartstore.sd')->firstOrFail();
        $tea = Product::withoutStoreScope()->where('sku', 'PRD-0005')->firstOrFail();

        // 1. حظر الكاشير بـ 403 من جميع نقاط الجرد وتحديث الأسعار
        Sanctum::actingAs($cashier);
        $this->getJson('/api/stocktakes')->assertStatus(403);
        $this->postJson('/api/stocktakes', [])->assertStatus(403);
        $this->patchJson("/api/products/{$tea->id}/quick-price", ['new_sell_price' => 999])->assertStatus(403);
        $this->postJson('/api/products/bulk-price-update', [
            'scope' => 'all',
            'percentage' => 10,
            'preview' => true,
        ])->assertStatus(403);

        // 2. المالك يبدأ جلسة جرد شاملة
        Sanctum::actingAs($owner);
        $startRes = $this->postJson('/api/stocktakes', [
            'notes' => 'جرد نهاية الشهر',
        ])->assertCreated();
        $stocktakeId = (int) $startRes->json('data.id');

        // 3. تسجيل جرد فعلي لشاي ليبتون (النظام = 8، الفعلي = 6 -> عجز 2 وحدة)
        $itemRes = $this->postJson("/api/stocktakes/{$stocktakeId}/items", [
            'product_id' => $tea->id,
            'actual_quantity' => 6,
            'reason' => 'damaged',
        ])->assertOk();

        $this->assertEquals(-2.0, (float) $itemRes->json('data.item.difference'));
        $this->assertLessThan(0, (float) $itemRes->json('data.item.financial_impact'));

        // 4. اعتماد الجرد داخل Transaction: تحديث المخزون ليطابق 6 + تسجيل حركة تسوية في stock_movements
        $approveRes = $this->postJson("/api/stocktakes/{$stocktakeId}/approve")->assertOk();
        $approveRes->assertJsonPath('data.status', 'completed');
        $this->assertGreaterThan(0, (float) $approveRes->json('data.total_shortage_value'));

        $remainingAfter = (float) ProductBatch::withoutStoreScope()
            ->where('product_id', $tea->id)
            ->where('branch_id', $owner->branch_id)
            ->sum('remaining_quantity');
        $this->assertEquals(6.0, $remainingAfter);

        $this->assertTrue(
            StockMovement::withoutStoreScope()
                ->where('product_id', $tea->id)
                ->where('notes', 'like', "%#{$stocktakeId}%")
                ->exists()
        );

        // 5. التحقق من ظهور التقرير المعتمد في أرشيف الجرد (GET /api/stocktakes)
        $this->getJson('/api/stocktakes')
            ->assertOk()
            ->assertJsonPath('data.0.id', $stocktakeId)
            ->assertJsonPath('data.0.status', 'completed');
    }

    /**
     * اختبار التعديل السريع لصنف واحد والتحديث الجماعي (معاينة + تنفيذ مع تقريب لأقرب 500 + سجل الأسعار)
     */
    public function test_quick_price_and_bulk_price_preview_and_apply_with_rounding(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, SmartStoreDemoSeeder::class]);

        $owner = User::withoutStoreScope()->where('email', 'owner@smartstore.sd')->firstOrFail();
        Sanctum::actingAs($owner);

        $sugar = Product::withoutStoreScope()->where('sku', 'PRD-0001')->firstOrFail();
        $originalPrice = (float) $sugar->sale_price;

        // 1. التعديل السريع لصنف واحد
        $this->patchJson("/api/products/{$sugar->id}/quick-price", [
            'new_sell_price' => 3100,
            'reason' => 'تحديث فوري بالباركود',
        ])->assertOk()
            ->assertJsonPath('data.sale_price', 3100);

        $this->assertTrue(
            ProductPriceHistory::withoutStoreScope()
                ->where('product_id', $sugar->id)
                ->where('old_sell_price', $originalPrice)
                ->where('new_sell_price', 3100)
                ->exists()
        );

        // 2. معاينة التحديث الجماعي (+10% وتقريب لأقرب 500) بدون تعديل قاعدة البيانات
        $previewRes = $this->postJson('/api/products/bulk-price-update', [
            'scope' => 'all',
            'percentage' => 10,
            'rounding_step' => 500,
            'reason' => 'تعديل سعر الصرف',
            'preview' => true,
        ])->assertOk();

        $previewRes->assertJsonPath('data.preview', true);
        // 3100 * 1.10 = 3410 -> أقرب 500 = 3500، ولكن القاعدة لم تتغير بعد
        $this->assertEquals(3100.0, (float) $sugar->fresh()->sale_price);

        // 3. التنفيذ الفعلي للتحديث الجماعي عبر chunkById(100)
        $applyRes = $this->postJson('/api/products/bulk-price-update', [
            'scope' => 'all',
            'percentage' => 10,
            'rounding_step' => 500,
            'reason' => 'تعديل سعر الصرف',
            'preview' => false,
        ])->assertOk();

        $applyRes->assertJsonPath('data.preview', false);
        $this->assertGreaterThan(0, (int) $applyRes->json('data.updated_count'));
        $this->assertEquals(3500.0, (float) $sugar->fresh()->sale_price);
        $this->assertTrue(
            ProductPriceHistory::withoutStoreScope()
                ->where('product_id', $sugar->id)
                ->where('new_sell_price', 3500)
                ->where('reason', 'تعديل سعر الصرف')
                ->exists()
        );
    }
}
