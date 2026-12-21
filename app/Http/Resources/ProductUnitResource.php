<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON لوحدة قياس المنتج (ProductUnitResource)
 */
class ProductUnitResource extends JsonResource
{
    /**
     * تحويل نموذج وحدة المنتج إلى مصفوفة JSON
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // إخفاء تكلفة الوحدة وسعر الاستبدال عن دور الكاشير
        $canViewCosts = $request->user()?->canViewFinancialCosts() ?? true;

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'product_id' => $this->product_id,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'localized_name' => $this->localized_name,
            'barcode' => $this->barcode,
            'conversion_factor' => (float) $this->conversion_factor,
            'cost_price' => $this->when($canViewCosts, (float) $this->cost_price),
            'sale_price' => (float) $this->sale_price,
            'replacement_price' => $this->when($canViewCosts, (float) $this->replacement_price),
            'is_base_unit' => (bool) $this->is_base_unit,
            'is_default_sale' => (bool) $this->is_default_sale,
            'is_default_purchase' => (bool) $this->is_default_purchase,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
