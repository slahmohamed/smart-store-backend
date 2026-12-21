<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON للمتجر (StoreResource)
 * يحوّل بيانات المتجر وإعداداته وعملته المترجمة إلى صيغة موحدة لتطبيق Flutter.
 */
class StoreResource extends JsonResource
{
    /**
     * تحويل نموذج المتجر إلى مصفوفة JSON
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'localized_name' => $this->localized_name,
            'slug' => $this->slug,
            'phone' => $this->phone,
            'email' => $this->email,
            'address_ar' => $this->address_ar,
            'address_en' => $this->address_en,
            'localized_address' => $this->localized_address,
            'tax_number' => $this->tax_number,
            'commercial_register' => $this->commercial_register,
            'currency_code' => $this->currency_code,
            'currency_symbol_ar' => $this->currency_symbol_ar,
            'currency_symbol_en' => $this->currency_symbol_en,
            'localized_currency_symbol' => $this->localized_currency_symbol,
            'default_locale' => $this->default_locale,
            'timezone' => $this->timezone,
            'default_tax_rate' => (float) $this->default_tax_rate,
            'logo_path' => $this->logo_path,
            'is_active' => (bool) $this->is_active,
            'enabled_features' => $this->resolvedFeatures(),
            'setting' => new StoreSettingResource($this->whenLoaded('setting')),
            'branches' => BranchResource::collection($this->whenLoaded('branches')),
        ];
    }
}
