<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON لدفعة الدفع المختلط (SalePaymentResource - شاشة 7 و 8)
 */
class SalePaymentResource extends JsonResource
{
    /**
     * تحويل نموذج الدفعة إلى مصفوفة JSON
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'payment_method_id' => $this->payment_method_id,
            'method_type' => $this->method_type,
            'amount' => (float) $this->amount,
            'reference_number' => $this->reference_number,
            'notes' => $this->notes,
            'payment_method' => new PaymentMethodResource($this->whenLoaded('paymentMethod')),
        ];
    }
}
