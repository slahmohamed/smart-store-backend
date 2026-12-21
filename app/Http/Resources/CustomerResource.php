<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON للعميل (CustomerResource)
 */
class CustomerResource extends JsonResource
{
    /**
     * تحويل نموذج العميل إلى مصفوفة JSON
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
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'localized_name' => $this->localized_name,
            'phone' => $this->phone,
            'email' => $this->email,
            'address_ar' => $this->address_ar,
            'address_en' => $this->address_en,
            'localized_address' => $this->localized_address,
            'credit_limit' => (float) $this->credit_limit,
            'current_balance' => (float) $this->current_balance,
            'is_default' => (bool) $this->is_default,
            'is_active' => (bool) $this->is_active,
            'notes' => $this->notes,
        ];
    }
}
