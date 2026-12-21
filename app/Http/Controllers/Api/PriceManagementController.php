<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\PriceManagementService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * متحكم التعديل السريع والجماعي للأسعار (PriceManagementController)
 * متاح حصرياً للمالك (owner) والمدير (manager)؛ أي محاولة وصول من الكاشير تُرفض بـ 403 Forbidden.
 */
class PriceManagementController extends Controller
{
    use ApiResponse;

    /**
     * حقن خدمة إدارة الأسعار
     */
    public function __construct(
        protected PriceManagementService $priceManagementService
    ) {}

    /**
     * التحقق الصارم من أن المستخدم مالك أو مدير فقط
     */
    private function isOwnerOrManager(Request $request): bool
    {
        return $request->user()?->hasAnyRole(['owner', 'manager']) ?? false;
    }

    /**
     * التعديل السريع لسعر بيع صنف واحد (PATCH /api/products/{product}/quick-price)
     * يحدّث سعر البيع و updated_at (لالتقاطه تلقائياً في Delta Sync) ويسجّل التغيير في product_price_histories.
     *
     * @param Request $request
     * @param Product $product
     * @return JsonResponse
     */
    public function quickPrice(Request $request, Product $product): JsonResponse
    {
        if (!$this->isOwnerOrManager($request)) {
            return $this->errorResponse('التعديل السريع للأسعار متاح للمالك والمدير فقط.', 403);
        }

        $validated = $request->validate([
            'new_sell_price' => ['required', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $this->priceManagementService->quickUpdatePrice(
            product: $product,
            newSellPrice: (float) $validated['new_sell_price'],
            reason: $validated['reason'] ?? null,
            user: $request->user()
        );

        return $this->successResponse(
            new ProductResource($updated),
            app()->getLocale() === 'en' ? 'Product price updated quickly.' : 'تم تحديث سعر الصنف بنجاح.'
        );
    }

    /**
     * التحديث الجماعي للأسعار بنسبة مئوية (+/-) مع خيار المعاينة والتقريب (POST /api/products/bulk-price-update)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function bulkPriceUpdate(Request $request): JsonResponse
    {
        if (!$this->isOwnerOrManager($request)) {
            return $this->errorResponse('التحديث الجماعي للأسعار متاح للمالك والمدير فقط.', 403);
        }

        $validated = $request->validate([
            'scope' => ['required', 'string', Rule::in(['all', 'category'])],
            'category_id' => ['required_if:scope,category', 'nullable', 'integer', 'exists:categories,id'],
            'percentage' => ['required', 'numeric', 'between:-95,500'],
            'rounding_step' => ['nullable', 'integer', Rule::in([0, 100, 500, 1000])],
            'reason' => ['nullable', 'string', 'max:255'],
            'preview' => ['nullable', 'boolean'],
        ]);

        $result = $this->priceManagementService->bulkUpdatePrices($validated, $request->user());

        $message = ($result['preview'] ?? false)
            ? (app()->getLocale() === 'en' ? 'Price preview generated.' : 'تم تجهيز معاينة الأسعار الجديدة.')
            : (app()->getLocale() === 'en'
                ? 'Bulk prices updated successfully.'
                : 'تم تطبيق تحديث الأسعار الجماعي بنجاح.');

        return $this->successResponse($result, $message);
    }
}
