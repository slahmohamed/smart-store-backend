<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON لحركة المخزون (StockMovementResource - شاشة 5 وتفاصيل الحركة)
 * يعرض مقدار التغير و stock_before و stock_after بدقة DECIMAL(15, 2) والمنتج والدفعة.
 */
class StockMovementResource extends JsonResource
{
    /**
     * تحويل نموذج حركة المخزون إلى مصفوفة JSON
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'branch_id' => $this->branch_id,
            'product_id' => $this->product_id,
            'product_batch_id' => $this->product_batch_id,
            'type' => $this->type,
            'quantity_change' => (float) $this->quantity_change,
            'stock_before' => (float) $this->stock_before,
            'stock_after' => (float) $this->stock_after,
            'unit_cost' => (float) $this->unit_cost,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'notes' => $this->notes,
            'product' => $this->whenLoaded('product', fn () => [
                'id' => $this->product->id,
                'name_ar' => $this->product->name_ar,
                'name_en' => $this->product->name_en,
                'localized_name' => $this->product->localized_name,
                'sku' => $this->product->sku,
            ]),
            'batch' => new ProductBatchResource($this->whenLoaded('productBatch')),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
