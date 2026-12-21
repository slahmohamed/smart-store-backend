<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON لبند فاتورة المبيعات (SaleItemResource - شاشة 8 إيصال البيع)
 */
class SaleItemResource extends JsonResource
{
    /**
     * تحويل نموذج بند البيع إلى مصفوفة JSON
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isArabic = str_starts_with(strtolower(app()->getLocale()), 'ar');
        $canViewCosts = $request->user()?->canViewFinancialCosts() ?? true;

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'product_id' => $this->product_id,
            'product_unit_id' => $this->product_unit_id,
            'product_batch_id' => $this->product_batch_id,
            'product_name_ar' => $this->product_name_ar,
            'product_name_en' => $this->product_name_en,
            'localized_product_name' => $isArabic ? $this->product_name_ar : ($this->product_name_en ?: $this->product_name_ar),
            'unit_name_ar' => $this->unit_name_ar,
            'unit_name_en' => $this->unit_name_en,
            'localized_unit_name' => $isArabic ? $this->unit_name_ar : ($this->unit_name_en ?: $this->unit_name_ar),
            'conversion_factor' => (float) $this->conversion_factor,
            'quantity' => (float) $this->quantity,
            'base_quantity' => (float) $this->base_quantity,
            'returned_quantity' => (float) $this->returned_quantity,
            'returnable_quantity' => $this->returnable_quantity,
            'original_price' => (float) ($this->original_price > 0 ? $this->original_price : $this->unit_price),
            'unit_price' => (float) $this->unit_price,
            'cost_price' => $this->when($canViewCosts, (float) $this->cost_price),
            'replacement_price' => $this->when($canViewCosts, (float) $this->replacement_price),
            'discount_amount' => (float) $this->discount_amount,
            'tax_amount' => (float) $this->tax_amount,
            'line_total' => (float) $this->line_total,
            'line_cost' => $this->when($canViewCosts, (float) $this->line_cost),
            'line_profit' => $this->when($canViewCosts, (float) $this->line_profit),
        ];
    }
}
