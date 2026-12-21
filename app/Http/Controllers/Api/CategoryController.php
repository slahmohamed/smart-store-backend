<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم فئات المنتجات (CategoryController)
 * يوفر عمليات العرض والإنشاء والتعديل والحذف الناعم لتصنيفات المنتجات داخل المتجر.
 */
class CategoryController extends Controller
{
    use ApiResponse;

    /**
     * عرض جميع فئات المتجر مع عدد المنتجات داخل كل فئة
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        $categories = Category::query()
            ->withCount('products')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return $this->successResponse(CategoryResource::collection($categories));
    }

    /**
     * إنشاء فئة منتجات جديدة
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name_ar' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'description_ar' => ['nullable', 'string'],
            'description_en' => ['nullable', 'string'],
            'icon' => ['nullable', 'string', 'max:60'],
            'color' => ['nullable', 'string', 'max:20'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['name_en'] = $validated['name_en'] ?? $validated['name_ar'];
        $category = Category::query()->create($validated);

        return $this->createdResponse(new CategoryResource($category));
    }

    /**
     * تعديل فئة قائمة
     *
     * @param Request $request
     * @param Category $category
     * @return JsonResponse
     */
    public function update(Request $request, Category $category): JsonResponse
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name_ar' => ['sometimes', 'required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'description_ar' => ['nullable', 'string'],
            'description_en' => ['nullable', 'string'],
            'icon' => ['nullable', 'string', 'max:60'],
            'color' => ['nullable', 'string', 'max:20'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $category->update($validated);

        return $this->successResponse(new CategoryResource($category));
    }

    /**
     * حذف فئة بشكل ناعم (SoftDelete)
     *
     * @param Category $category
     * @return JsonResponse
     */
    public function destroy(Category $category): JsonResponse
    {
        $category->delete();

        return $this->successResponse(null);
    }
}
