<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON لإعدادات المتجر (StoreSettingResource - الشاشات 15 و 18)
 * يعرض المنطقة الزمنية (timezone) والبلد (country) وإعدادات اللغة والعملة والضرائب والنسخ الاحتياطي.
 */
class StoreSettingResource extends JsonResource
{
    /**
     * تحويل نموذج إعدادات المتجر إلى مصفوفة JSON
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
            'country' => $this->country,
            'timezone' => $this->timezone,
            'locale' => $this->locale,
            'currency_code' => $this->currency_code,
            'currency_symbol_ar' => $this->currency_symbol_ar,
            'currency_symbol_en' => $this->currency_symbol_en,
            'secondary_currency' => $this->secondary_currency ?? 'USD',
            'exchange_rate' => (float) ($this->exchange_rate ?? 2500.0),
            'inflation_rate' => (float) ($this->inflation_rate ?? 0.0),
            'number_format' => $this->number_format,
            'date_format' => $this->date_format,
            'tax_enabled' => (bool) $this->tax_enabled,
            'default_tax_rate' => (float) $this->default_tax_rate,
            'max_discount_percent' => (float) ($this->max_discount_percent ?? 10.0),
            'expiry_alert_days' => (int) $this->expiry_alert_days,
            'low_stock_alert_enabled' => (bool) $this->low_stock_alert_enabled,
            'allow_negative_stock' => (bool) $this->allow_negative_stock,
            'dark_mode' => (bool) $this->dark_mode,
            'auto_backup_enabled' => (bool) $this->auto_backup_enabled,
            'last_backup_at' => $this->last_backup_at?->toIso8601String(),
            'receipt_header_ar' => $this->receipt_header_ar,
            'receipt_header_en' => $this->receipt_header_en,
            'receipt_footer_ar' => $this->receipt_footer_ar,
            'receipt_footer_en' => $this->receipt_footer_en,
            'localized_receipt_header' => $this->localized_receipt_header,
            'localized_receipt_footer' => $this->localized_receipt_footer,
        ];
    }
}
