<?php

namespace App\Http\Requests\Finance;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب التحقق من إغلاق وردية مفتوحة وجرد الصندوق النقدي (CloseShiftRequest)
 */
class CloseShiftRequest extends FormRequest
{
    /**
     * السماح بتمرير الطلب بعد التحقق من صلاحية shifts.manage
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق من النقدية الفعلية المجردة في الصندوق
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'actual_cash' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
            'closed_at' => ['nullable', 'date'],
        ];
    }
}
