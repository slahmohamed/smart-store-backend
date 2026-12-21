<?php

namespace App\Http\Resources;

use App\Support\StoreContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON للمنتج (ProductResource - شاشة 3 و 4 ونقطة البيع 6)
 * يعرض التسعير الثلاثي (cost_price, sale_price, replacement_price القابل للفراغ)،
 * والكمية المتاحة في الفرع النشط، وتعدد الوحدات ودفعات الصلاحية FEFO.
 */
class ProductResource extends JsonResource
{
    /**
     * تحويل نموذج المنتج إلى مصفوفة JSON
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $branchId = StoreContext::getBranchId();

        // حساب المخزون المتاح من الدفعات المحمّلة مسبقاً لتجنب استعلامات N+1
        $currentStock = $this->relationLoaded('batches')
            ? round((float) $this->batches
                ->filter(fn ($b) => $b->is_active && ($branchId === null || (int) $b->branch_id === $branchId))
                ->sum('remaining_quantity'), 2)
            : round($this->availableStock($branchId), 2);

        // التحقق مما إذا كان المستخدم يملك صلاحية رؤية التكلفة وهامش الربح (تُخفى نهائياً عن الكاشير)
        $canViewCosts = $request->user()?->canViewFinancialCosts() ?? true;
        $costPrice = (float) $this->cost_price;
        $salePrice = (float) $this->sale_price;
        $profitMargin = $salePrice > 0 ? round((($salePrice - $costPrice) / $salePrice) * 100, 2) : 0.0;

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'category_id' => $this->category_id,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'localized_name' => $this->localized_name,
            'description_ar' => $this->description_ar,
            'description_en' => $this->description_en,
            'localized_description' => $this->localized_description,
            'base_unit_ar' => $this->base_unit_ar,
            'base_unit_en' => $this->base_unit_en,
            'localized_base_unit' => $this->localized_base_unit,
            // حقول فك الوحدات التلقائي (وحدة الشراء، وحدة البيع، ومعامل التحويل)
            'purchase_unit' => $this->purchase_unit ?? 'وحدة',
            'sell_unit' => $this->sell_unit ?? ($this->base_unit_ar ?? 'حبة'),
            'conversion_factor' => (float) ($this->conversion_factor ?? 1.0),
            'weight' => $this->weight !== null ? (float) $this->weight : null,
            'weight_unit' => $this->weight_unit,
            // إخفاء سعر التكلفة وسعر الاستبدال وهامش الربح تماماً عن دور الكاشير
            'cost_price' => $this->when($canViewCosts, $costPrice),
            'sale_price' => $salePrice,
            // حقول العرض والخصم التلقائي والسعر النهائي بعد العرض
            'discount_percent' => (float) ($this->discount_percent ?? 0),
            'discount_start_date' => $this->discount_start_date?->toDateString(),
            'discount_end_date' => $this->discount_end_date?->toDateString(),
            'has_active_discount' => $this->hasActiveDiscount(),
            'active_discount_percent' => $this->active_discount_percent,
            'effective_sale_price' => $this->effective_sale_price,
            'replacement_price' => $this->when($canViewCosts, $this->replacement_price !== null ? (float) $this->replacement_price : null),
            'replacement_cost' => $this->when($canViewCosts, $this->replacement_cost !== null ? (float) $this->replacement_cost : ($this->replacement_price !== null ? (float) $this->replacement_price : $costPrice)),
            'profit_margin' => $this->when($canViewCosts, $profitMargin),
            'min_stock_level' => (float) $this->min_stock_level,
            'current_stock' => $currentStock,
            'is_low_stock' => $this->track_inventory && $currentStock > 0 && $currentStock <= (float) $this->min_stock_level,
            'is_out_of_stock' => $this->track_inventory && $currentStock <= 0,
            'tax_rate' => (float) $this->tax_rate,
            'track_expiry' => (bool) $this->track_expiry,
            'track_inventory' => (bool) $this->track_inventory,
            'image_path' => $this->image_path,
            'is_active' => (bool) $this->is_active,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'units' => ProductUnitResource::collection($this->whenLoaded('units')),
            'batches' => ProductBatchResource::collection($this->whenLoaded('batches')),
            'recent_movements' => StockMovementResource::collection($this->whenLoaded('stockMovements')),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
