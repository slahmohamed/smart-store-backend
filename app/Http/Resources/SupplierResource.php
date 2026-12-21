<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON للمورد (SupplierResource - شاشة 9 و 10)
 */
class SupplierResource extends JsonResource
{
    /**
     * تحويل نموذج المورد إلى مصفوفة JSON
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
            'contact_person' => $this->contact_person,
            'phone' => $this->phone,
            'email' => $this->email,
            'address_ar' => $this->address_ar,
            'address_en' => $this->address_en,
            'localized_address' => $this->localized_address,
            'tax_number' => $this->tax_number,
            'current_balance' => (float) $this->current_balance,
            'is_active' => (bool) $this->is_active,
            'notes' => $this->notes,
        ];
    }
}
