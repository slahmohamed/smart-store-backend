<?php

namespace App\Http\Requests\Party;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب التحقق من إضافة أو تعديل عميل (StoreCustomerRequest)
 */
class StoreCustomerRequest extends FormRequest
{
    /**
     * السماح بتمرير الطلب بعد التحقق من الصلاحيات
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق من بيانات العميل وسقف ائتمانه
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'name_ar' => ['required', 'string', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address_ar' => ['nullable', 'string', 'max:255'],
            'address_en' => ['nullable', 'string', 'max:255'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
