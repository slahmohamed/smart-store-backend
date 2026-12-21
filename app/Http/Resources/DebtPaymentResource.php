<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON لسند سداد الدين (DebtPaymentResource)
 */
class DebtPaymentResource extends JsonResource
{
    /**
     * تحويل نموذج سند سداد الدين إلى مصفوفة JSON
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
            'shift_id' => $this->shift_id,
            'direction' => $this->direction,
            'payable_type' => class_basename((string) $this->payable_type),
            'payable_id' => $this->payable_id,
            'payable_name' => $this->whenLoaded('payable', fn () => $this->payable?->localized_name),
            'amount' => (float) $this->amount,
            'balance_before' => (float) $this->balance_before,
            'balance_after' => (float) $this->balance_after,
            'payment_method' => $this->payment_method,
            'reference_number' => $this->reference_number,
            'notes' => $this->notes,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
        ];
    }
}
