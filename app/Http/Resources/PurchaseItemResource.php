<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON لبند فاتورة المشتريات (PurchaseItemResource - شاشة 10)
 */
class PurchaseItemResource extends JsonResource
{
    /**
     * تحويل نموذج بند الشراء إلى مصفوفة JSON
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'product_id' => $this->product_id,
            'product_unit_id' => $this->product_unit_id,
            'product_batch_id' => $this->product_batch_id,
            'batch_number' => $this->batch_number,
            'expiry_date' => $this->expiry_date?->toDateString(),
            'quantity' => (float) $this->quantity,
            'conversion_factor' => (float) $this->conversion_factor,
            'base_quantity' => (float) $this->base_quantity,
            'cost_price' => (float) $this->cost_price,
            'sale_price' => $this->sale_price !== null ? (float) $this->sale_price : null,
            'replacement_price' => $this->replacement_price !== null ? (float) $this->replacement_price : null,
            'discount_amount' => (float) $this->discount_amount,
            'tax_amount' => (float) $this->tax_amount,
            'line_total' => (float) $this->line_total,
            'product' => $this->whenLoaded('product', fn () => [
                'id' => $this->product->id,
                'name_ar' => $this->product->name_ar,
                'name_en' => $this->product->name_en,
                'localized_name' => $this->product->localized_name,
                'sku' => $this->product->sku,
            ]),
        ];
    }
}
