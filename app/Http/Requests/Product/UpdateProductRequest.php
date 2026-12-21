<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب التحقق من تعديل بيانات منتج قائم (UpdateProductRequest - شاشة 4)
 * يدعم التحديث الجزئي للأسعار (بما فيها replacement_price القابل للفراغ) والوحدات والحد الأدنى للمخزون.
 */
class UpdateProductRequest extends FormRequest
{
    /**
     * السماح بتمرير الطلب للمتحكم بعد التحقق من الصلاحيات عبر Middleware
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق للتحديث الجزئي لبطاقة المنتج
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'sku' => ['nullable', 'string', 'max:60'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'name_ar' => ['sometimes', 'required', 'string', 'max:200'],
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
            'cost_price' => ['sometimes', 'numeric', 'min:0'],
            'sale_price' => ['sometimes', 'numeric', 'min:0'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount_start_date' => ['nullable', 'date'],
            'discount_end_date' => ['nullable', 'date'],
            'price_change_reason' => ['nullable', 'string', 'max:255'],
            'replacement_price' => ['nullable', 'numeric', 'min:0'],
            'replacement_cost' => ['nullable', 'numeric', 'min:0'],
            'min_stock_level' => ['nullable', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'track_expiry' => ['nullable', 'boolean'],
            'track_inventory' => ['nullable', 'boolean'],
            'image_path' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            // وحدات القياس الإضافية (مثل كرتونة 24 حبة، دستة 12 حبة، باكت 6 حبات)
            'units' => ['nullable', 'array'],
            'units.*.id' => ['nullable', 'integer'],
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
