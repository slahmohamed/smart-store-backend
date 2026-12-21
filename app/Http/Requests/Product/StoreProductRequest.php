<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب التحقق من إنشاء منتج جديد (StoreProductRequest - شاشة 3 و 4)
 * يشمل التسعير الثلاثي (cost_price, sale_price, replacement_price القابل للفراغ)،
 * وتعدد الوحدات (units)، والرصيد الافتتاحي وتاريخ الصلاحية للدفعة الأولى.
 */
class StoreProductRequest extends FormRequest
{
    /**
     * التحقق من صلاحية المستخدم لإضافة منتج
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق من حقول المنتج ووحداته ودفعته الافتتاحية
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'sku' => ['nullable', 'string', 'max:60'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'name_ar' => ['required', 'string', 'max:200'],
            'name_en' => ['nullable', 'string', 'max:200'],
            'description_ar' => ['nullable', 'string'],
            'description_en' => ['nullable', 'string'],
            'base_unit_ar' => ['nullable', 'string', 'max:50'],
            'base_unit_en' => ['nullable', 'string', 'max:50'],
            // حقول فك الوحدات التلقائي (وحدة الشراء، وحدة البيع، معامل التحويل)
            'purchase_unit' => ['nullable', 'string', 'max:60'],
            'sell_unit' => ['nullable', 'string', 'max:60'],
            'conversion_factor' => ['nullable', 'numeric', 'gt:0'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'weight_unit' => ['nullable', 'string', 'max:20'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'sale_price' => ['required', 'numeric', 'min:0'],
            // حقول العروض التلقائية المجدولة على المنتج
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount_start_date' => ['nullable', 'date'],
            'discount_end_date' => ['nullable', 'date', 'after_or_equal:discount_start_date'],
            'replacement_price' => ['nullable', 'numeric', 'min:0'],
            'replacement_cost' => ['nullable', 'numeric', 'min:0'],
            'min_stock_level' => ['nullable', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'track_expiry' => ['nullable', 'boolean'],
            'track_inventory' => ['nullable', 'boolean'],
            'image_path' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            // الرصيد الافتتاحي الاختياري عند إنشاء المنتج (مع تاريخ الإنتاج وأيام التنبيه)
            'initial_stock' => ['nullable', 'numeric', 'min:0'],
            'initial_batch_number' => ['nullable', 'string', 'max:80'],
            'initial_manufacture_date' => ['nullable', 'date'],
            'initial_expiry_date' => ['nullable', 'date'],
            'initial_alert_before_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            // وحدات القياس الإضافية الاختيارية (مثل كرتونة / دستة)
            'units' => ['nullable', 'array'],
            'units.*.name_ar' => ['required_with:units', 'string', 'max:60'],
            'units.*.name_en' => ['nullable', 'string', 'max:60'],
            'units.*.barcode' => ['nullable', 'string', 'max:100'],
            'units.*.conversion_factor' => ['required_with:units', 'numeric', 'gt:0'],
            'units.*.cost_price' => ['nullable', 'numeric', 'min:0'],
            'units.*.sale_price' => ['required_with:units', 'numeric', 'min:0'],
            'units.*.replacement_price' => ['nullable', 'numeric', 'min:0'],
            'units.*.is_default_sale' => ['nullable', 'boolean'],
            'units.*.is_default_purchase' => ['nullable', 'boolean'],
        ];
    }
}
