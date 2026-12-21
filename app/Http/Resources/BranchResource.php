<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON للفرع (BranchResource)
 */
class BranchResource extends JsonResource
{
    /**
     * تحويل نموذج الفرع إلى مصفوفة JSON
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'store_id' => $this->store_id,
            'code' => $this->code,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'localized_name' => $this->localized_name,
            'phone' => $this->phone,
            'address_ar' => $this->address_ar,
            'address_en' => $this->address_en,
            'localized_address' => $this->localized_address,
            'is_main' => (bool) $this->is_main,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
