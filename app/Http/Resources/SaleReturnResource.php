<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON لمرتجع المبيعات (SaleReturnResource)
 */
class SaleReturnResource extends JsonResource
{
    /**
     * تحويل نموذج مرتجع المبيعات إلى مصفوفة JSON
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'sale_id' => $this->sale_id,
            'return_number' => $this->return_number,
            'reason' => $this->reason,
            'total_amount' => (float) $this->total_amount,
            'refunded_amount' => (float) $this->refunded_amount,
            'refund_method' => $this->refund_method,
            'restock_inventory' => (bool) $this->restock_inventory,
            'status' => $this->status,
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'id' => $i->id,
                'sale_item_id' => $i->sale_item_id,
                'product_id' => $i->product_id,
                'product_name' => $i->product?->localized_name,
                'quantity' => (float) $i->quantity,
                'unit_price' => (float) $i->unit_price,
                'line_total' => (float) $i->line_total,
                'restocked' => (bool) $i->restocked,
            ])),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
