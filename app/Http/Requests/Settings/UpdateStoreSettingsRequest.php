<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب التحقق من تحديث إعدادات المتجر (UpdateStoreSettingsRequest - الشاشات 15 و 18)
 * يشمل المنطقة الزمنية (timezone) وحقل البلد (country) واللغة والعملة وتنسيق الأرقام والتاريخ والوضع الداكن والضرائب.
 */
class UpdateStoreSettingsRequest extends FormRequest
{
    /**
     * السماح بتمرير الطلب بعد التحقق من صلاحية settings.manage
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق من إعدادات المتجر
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'country' => ['sometimes', 'string', 'max:100'],
            'timezone' => ['sometimes', 'string', 'timezone:all', 'max:60'],
            'locale' => ['sometimes', 'string', 'in:ar,en'],
            'currency_code' => ['sometimes', 'string', 'max:10'],
            'currency_symbol_ar' => ['sometimes', 'string', 'max:20'],
            'currency_symbol_en' => ['sometimes', 'string', 'max:20'],
            // إعدادات العملة الصعبة المرجعية وسعر الصرف اليومي والتضخم وسقف الخصم
            'secondary_currency' => ['sometimes', 'string', 'in:USD,EUR,GBP'],
            'exchange_rate' => ['sometimes', 'numeric', 'gt:0'],
            'inflation_rate' => ['sometimes', 'numeric', 'min:0', 'max:500'],
            'number_format' => ['sometimes', 'string', 'max:30'],
            'date_format' => ['sometimes', 'string', 'max:30'],
            'tax_enabled' => ['sometimes', 'boolean'],
            'default_tax_rate' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'max_discount_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'expiry_alert_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'low_stock_alert_enabled' => ['sometimes', 'boolean'],
            'allow_negative_stock' => ['sometimes', 'boolean'],
            'dark_mode' => ['sometimes', 'boolean'],
            'auto_backup_enabled' => ['sometimes', 'boolean'],
            'receipt_header_ar' => ['nullable', 'string', 'max:255'],
            'receipt_header_en' => ['nullable', 'string', 'max:255'],
            'receipt_footer_ar' => ['nullable', 'string', 'max:255'],
            'receipt_footer_en' => ['nullable', 'string', 'max:255'],
        ];
    }
}
