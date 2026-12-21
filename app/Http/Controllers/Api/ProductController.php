<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\ProductUnit;
use App\Models\StockMovement;
use App\Services\InventoryService;
use App\Services\PlanQuotaService;
use App\Support\StoreContext;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * متحكم إدارة المنتجات (ProductController - شاشة 3 قائمة المنتجات وشاشة 4 تفاصيل المنتج)
 * يدعم البحث بالاسم أو الباركود أو SKU، تعدد الوحدات، الرصيد الافتتاحي بالدفعة، وتوثيق تغيّر الأسعار في AuditLog.
 */
class ProductController extends Controller
{
    use ApiResponse;

    /**
     * حقن خدمة المخزون وخدمة التحقق من حصص باقة المتجر
     */
    public function __construct(
        protected InventoryService $inventoryService,
        protected PlanQuotaService $planQuotaService
    ) {}

    /**
     * عرض قائمة المنتجات مع البحث والفلترة والتقسيم إلى صفحات (paginate 50 وتحديد الأعمدة لحماية الرام)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(50, max(10, (int) $request->query('per_page', 50)));
        $search = trim((string) $request->query('search', ''));

        $query = Product::query()
            ->select([
                'id', 'uuid', 'store_id', 'category_id', 'sku', 'barcode',
                'name_ar', 'name_en', 'description_ar', 'description_en',
                'base_unit_ar', 'base_unit_en', 'weight', 'weight_unit',
                'cost_price', 'sale_price', 'replacement_price',
                'discount_percent', 'discount_start_date', 'discount_end_date',
                'tax_rate', 'min_stock_level', 'track_inventory', 'track_expiry',
                'image_path', 'is_active', 'created_at', 'updated_at',
            ])
            ->with(['category:id,name_ar,name_en', 'units', 'batches'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('name_ar', 'like', "%{$search}%")
                        ->orWhere('name_en', 'like', "%{$search}%")
                        ->orWhere('barcode', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', (int) $request->query('category_id')))
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOL)))
            ->latest('id');

        $paginator = $query->paginate($perPage);

        return $this->paginatedResponse(ProductResource::collection($paginator), $paginator);
    }

    /**
     * البحث السريع عن منتج بواسطة الباركود (سواء باركود المنتج الأساسي أو باركود إحدى وحداته مثل الكرتونة)
     *
     * @param string $barcode
     * @return JsonResponse
     */
    public function findByBarcode(string $barcode): JsonResponse
    {
        $product = Product::query()
            ->with(['category', 'units', 'batches'])
            ->where('barcode', $barcode)
            ->orWhereHas('units', fn ($q) => $q->where('barcode', $barcode))
            ->first();

        if ($product === null) {
            return $this->errorResponse(
                app()->getLocale() === 'en' ? 'Product not found for this barcode.' : 'لم يتم العثور على منتج بهذا الباركود.',
                404
            );
        }

        return $this->successResponse(new ProductResource($product));
    }

    /**
     * إنشاء منتج جديد مع الوحدة الأساسية والوحدات الإضافية والرصيد الافتتاحي داخل معاملة DB::transaction
     *
     * @param StoreProductRequest $request
     * @return JsonResponse
     */
    public function store(StoreProductRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();

        // التحقق التلقائي من حد المنتجات المسموح به في باقة المتجر قبل الإضافة
        $this->planQuotaService->assertCanCreateProduct((int) $user->store_id);

        $branchId = StoreContext::getBranchId() ?? (int) $user->branch_id;

        $product = DB::transaction(function () use ($validated, $user, $branchId): Product {
            $product = Product::query()->create([
                'category_id' => $validated['category_id'] ?? null,
                'sku' => $validated['sku'] ?? ('PRD-' . strtoupper(substr(uniqid(), -6))),
                'barcode' => $validated['barcode'] ?? null,
                'name_ar' => $validated['name_ar'],
                'name_en' => $validated['name_en'] ?? $validated['name_ar'],
                'description_ar' => $validated['description_ar'] ?? null,
                'description_en' => $validated['description_en'] ?? null,
                'base_unit_ar' => $validated['base_unit_ar'] ?? ($validated['sell_unit'] ?? 'حبة'),
                'base_unit_en' => $validated['base_unit_en'] ?? 'Piece',
                'purchase_unit' => $validated['purchase_unit'] ?? 'وحدة',
                'sell_unit' => $validated['sell_unit'] ?? ($validated['base_unit_ar'] ?? 'حبة'),
                'conversion_factor' => $validated['conversion_factor'] ?? 1.000,
                'weight' => $validated['weight'] ?? null,
                'weight_unit' => $validated['weight_unit'] ?? null,
                'cost_price' => $validated['cost_price'],
                'sale_price' => $validated['sale_price'],
                'discount_percent' => $validated['discount_percent'] ?? 0.00,
                'discount_start_date' => $validated['discount_start_date'] ?? null,
                'discount_end_date' => $validated['discount_end_date'] ?? null,
                'replacement_price' => $validated['replacement_price'] ?? ($validated['replacement_cost'] ?? null),
                'replacement_cost' => $validated['replacement_cost'] ?? ($validated['replacement_price'] ?? $validated['cost_price']),
                'min_stock_level' => $validated['min_stock_level'] ?? 0,
                'tax_rate' => $validated['tax_rate'] ?? 0,
                'track_expiry' => $validated['track_expiry'] ?? true,
                'track_inventory' => $validated['track_inventory'] ?? true,
                'image_path' => $validated['image_path'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            // إنشاء الوحدة الأساسية تلقائياً (معامل تحويل = 1)
            ProductUnit::query()->create([
                'product_id' => $product->id,
                'name_ar' => $product->base_unit_ar,
                'name_en' => $product->base_unit_en,
                'barcode' => $product->barcode,
                'conversion_factor' => 1.0000,
                'cost_price' => $product->cost_price,
                'sale_price' => $product->sale_price,
                'replacement_price' => $product->replacement_price ?? $product->cost_price,
                'is_base_unit' => true,
                'is_default_sale' => true,
                'is_active' => true,
            ]);

            // إضافة الوحدات الكبرى الإضافية (مثل الكرتونة أو الدستة) إن وُجدت
            foreach ($validated['units'] ?? [] as $u) {
                ProductUnit::query()->create([
                    'product_id' => $product->id,
                    'name_ar' => $u['name_ar'],
                    'name_en' => $u['name_en'] ?? $u['name_ar'],
                    'barcode' => $u['barcode'] ?? null,
                    'conversion_factor' => $u['conversion_factor'],
                    'cost_price' => $u['cost_price'] ?? round((float) $product->cost_price * (float) $u['conversion_factor'], 2),
                    'sale_price' => $u['sale_price'],
                    'replacement_price' => $u['replacement_price'] ?? round((float) ($product->replacement_price ?? $product->cost_price) * (float) $u['conversion_factor'], 2),
                    'is_base_unit' => false,
                    'is_default_sale' => $u['is_default_sale'] ?? false,
                    'is_default_purchase' => $u['is_default_purchase'] ?? false,
                    'is_active' => true,
                ]);
            }

            // إضافة الرصيد الافتتاحي إن تم إدخاله عند تعريف المنتج
            if (!empty($validated['initial_stock']) && (float) $validated['initial_stock'] > 0 && $branchId > 0) {
                $this->inventoryService->addStock(
                    branchId: $branchId,
                    product: $product,
                    baseQuantity: (float) $validated['initial_stock'],
                    costPrice: (float) $product->cost_price,
                    replacementPrice: $product->replacement_price !== null ? (float) $product->replacement_price : null,
                    batchNumber: $validated['initial_batch_number'] ?? null,
                    expiryDate: $validated['initial_expiry_date'] ?? null,
                    movementType: StockMovement::TYPE_OPENING_STOCK,
                    userId: $user->id,
                    notes: 'رصيد افتتاحي عند إنشاء المنتج',
                    manufactureDate: $validated['initial_manufacture_date'] ?? null,
                    alertBeforeDays: (int) ($validated['initial_alert_before_days'] ?? 60)
                );
            }

            return $product->load(['category', 'units', 'batches']);
        });

        return $this->createdResponse(new ProductResource($product));
    }

    /**
     * عرض تفاصيل المنتج الكاملة (شاشة 4): الأسعار الثلاثية، الوحدات، دفعات الصلاحية، وآخر 15 حركة مخزنية
     *
     * @param Product $product
     * @return JsonResponse
     */
    public function show(Product $product): JsonResponse
    {
        $product->load([
            'category',
            'units',
            'batches' => fn ($q) => $q->orderBy('expiry_date'),
            'stockMovements' => fn ($q) => $q->with('user:id,name')->latest('id')->limit(15),
        ]);

        return $this->successResponse(new ProductResource($product));
    }

    /**
     * تحديث بيانات المنتج مع تسجيل تغييرات الأسعار في سجل التدقيق (AuditLog)
     *
     * @param UpdateProductRequest $request
     * @param Product $product
     * @return JsonResponse
     */
    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $validated = $request->validated();
        $oldCost = (float) $product->cost_price;
        $oldSell = (float) $product->sale_price;
        $oldPrices = [
            'cost_price' => $oldCost,
            'sale_price' => $oldSell,
            'replacement_price' => $product->replacement_price !== null ? (float) $product->replacement_price : null,
        ];

        $reason = $validated['price_change_reason'] ?? null;
        $hasUnitsPayload = array_key_exists('units', $validated);
        $unitsPayload = $validated['units'] ?? [];
        unset($validated['price_change_reason'], $validated['units']);

        DB::transaction(function () use ($product, $validated, $hasUnitsPayload, $unitsPayload): void {
            // مزامنة replacement_cost و replacement_price معاً عند تحديث أي منهما
            if (array_key_exists('replacement_cost', $validated) && !array_key_exists('replacement_price', $validated)) {
                $validated['replacement_price'] = $validated['replacement_cost'];
            } elseif (array_key_exists('replacement_price', $validated) && !array_key_exists('replacement_cost', $validated)) {
                $validated['replacement_cost'] = $validated['replacement_price'];
            }
            $product->update($validated);

            // مزامنة اسم وباركود وأسعار الوحدة الأساسية (is_base_unit) تلقائياً عند تحديث بيانات المنتج
            $baseUnit = $product->units()->where('is_base_unit', true)->first();
            $baseUnitAttrs = [
                'name_ar' => $product->base_unit_ar,
                'name_en' => $product->base_unit_en,
                'barcode' => $product->barcode,
                'cost_price' => $product->cost_price,
                'sale_price' => $product->sale_price,
                'replacement_price' => $product->replacement_price ?? $product->cost_price,
                'is_active' => true,
            ];
            if ($baseUnit !== null) {
                $baseUnit->update($baseUnitAttrs);
            } else {
                ProductUnit::query()->create(array_merge($baseUnitAttrs, [
                    'product_id' => $product->id,
                    'conversion_factor' => 1.0000,
                    'is_base_unit' => true,
                    'is_default_sale' => true,
                ]));
            }

            // مزامنة الوحدات الإضافية (مثل الكرتونة 24 حبة والدستة 12 حبة) عند إرسال مصفوفة units
            if ($hasUnitsPayload) {
                $keptIds = [];
                foreach ($unitsPayload as $u) {
                    $factor = (float) $u['conversion_factor'];
                    $unitData = [
                        'name_ar' => trim((string) $u['name_ar']),
                        'name_en' => trim((string) ($u['name_en'] ?? $u['name_ar'])),
                        'barcode' => !empty($u['barcode']) ? trim((string) $u['barcode']) : null,
                        'conversion_factor' => $factor,
                        'cost_price' => $u['cost_price'] ?? round((float) $product->cost_price * $factor, 2),
                        'sale_price' => (float) $u['sale_price'],
                        'replacement_price' => $u['replacement_price'] ?? round((float) ($product->replacement_price ?? $product->cost_price) * $factor, 2),
                        'is_base_unit' => false,
                        'is_default_sale' => (bool) ($u['is_default_sale'] ?? false),
                        'is_default_purchase' => (bool) ($u['is_default_purchase'] ?? false),
                        'is_active' => true,
                    ];

                    $existingUnit = !empty($u['id'])
                        ? $product->units()->where('is_base_unit', false)->where('id', (int) $u['id'])->first()
                        : null;

                    if ($existingUnit !== null) {
                        $existingUnit->update($unitData);
                        $keptIds[] = $existingUnit->id;
                    } else {
                        $createdUnit = ProductUnit::query()->create(array_merge($unitData, [
                            'product_id' => $product->id,
                        ]));
                        $keptIds[] = $createdUnit->id;
                    }
                }

                // تعطيل الوحدات الإضافية التي أزالها المستخدم مع الحفاظ على سلامة الفواتير التاريخية
                $product->units()
                    ->where('is_base_unit', false)
                    ->when(!empty($keptIds), fn ($q) => $q->whereNotIn('id', $keptIds))
                    ->update(['is_active' => false]);
            }
        });

        $newCost = (float) $product->cost_price;
        $newSell = (float) $product->sale_price;

        // تسجيل تلقائي في جدول product_price_histories عند أي تغيير في سعر الشراء أو سعر البيع
        // مع الحفاظ الكامل على تثبيت cost_price في الفواتير التاريخية السابقة لحماية دقة رأس المال
        if ($oldCost !== $newCost || $oldSell !== $newSell) {
            ProductPriceHistory::query()->create([
                'store_id' => $product->store_id,
                'product_id' => $product->id,
                'user_id' => $request->user()?->id,
                'old_cost_price' => $oldCost,
                'new_cost_price' => $newCost,
                'old_sell_price' => $oldSell,
                'new_sell_price' => $newSell,
                'reason' => $reason ?? 'تحديث سعر المنتج',
                'created_at' => now(),
            ]);
        }

        // توثيق أي تعديل في الأسعار داخل سجل التدقيق الشامل
        if (
            array_key_exists('cost_price', $validated)
            || array_key_exists('sale_price', $validated)
            || array_key_exists('replacement_price', $validated)
        ) {
            AuditLog::record(
                action: 'price_changed',
                auditable: $product,
                oldValues: $oldPrices,
                newValues: [
                    'cost_price' => $newCost,
                    'sale_price' => $newSell,
                    'replacement_price' => $product->replacement_price !== null ? (float) $product->replacement_price : null,
                ]
            );
        }

        return $this->successResponse(new ProductResource($product->load(['category', 'units', 'batches'])));
    }

    /**
     * عرض سجل تغيّر أسعار الشراء والبيع للمنتج مرتباً من الأحدث للأقدم
     *
     * @param Request $request
     * @param Product $product
     * @return JsonResponse
     */
    public function priceHistory(Request $request, Product $product): JsonResponse
    {
        $canViewCosts = $request->user()?->canViewFinancialCosts() ?? true;

        $rows = ProductPriceHistory::query()
            ->with('user:id,name')
            ->where('product_id', $product->id)
            ->latest('created_at')
            ->limit(50)
            ->get()
            ->map(fn (ProductPriceHistory $h): array => [
                'id' => $h->id,
                'product_id' => $h->product_id,
                'old_cost_price' => $canViewCosts ? (float) $h->old_cost_price : null,
                'new_cost_price' => $canViewCosts ? (float) $h->new_cost_price : null,
                'old_sell_price' => (float) $h->old_sell_price,
                'new_sell_price' => (float) $h->new_sell_price,
                'reason' => $h->reason,
                'user_name' => $h->user?->name ?? '-',
                'created_at' => $h->created_at?->toIso8601String(),
            ])
            ->values();

        return $this->successResponse($rows);
    }

    /**
     * رفع وتحديث صورة المنتج (multipart/form-data) وتخزينها في قرص public
     *
     * @param Request $request طلب يحتوي على ملف الصورة (image)
     * @param Product $product المنتج المستهدف
     * @return JsonResponse
     */
    public function uploadImage(Request $request, Product $product): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        // حذف الصورة القديمة من التخزين عند استبدالها للحفاظ على المساحة
        if (!empty($product->image_path)) {
            $oldRelative = ltrim(str_replace('/storage/', '', $product->image_path), '/');
            Storage::disk('public')->delete($oldRelative);
        }

        $storedPath = $request->file('image')->store('products/store_' . $product->store_id, 'public');
        $publicPath = '/storage/' . $storedPath;
        $product->update(['image_path' => $publicPath]);

        return $this->successResponse(
            new ProductResource($product->load(['category', 'units', 'batches'])),
            app()->getLocale() === 'en' ? 'Product image updated.' : 'تم رفع صورة المنتج بنجاح.'
        );
    }

    /**
     * حذف المنتج بشكل ناعم (SoftDelete) حفاظاً على سلامة الفواتير التاريخية
     *
     * @param Product $product
     * @return JsonResponse
     */
    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        return $this->successResponse(null);
    }
}
