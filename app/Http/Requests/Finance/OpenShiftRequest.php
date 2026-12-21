<?php

namespace App\Http\Requests\Finance;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب التحقق من فتح وردية كاشير جديدة (OpenShiftRequest)
 */
class OpenShiftRequest extends FormRequest
{
    /**
     * السماح بتمرير الطلب بعد التحقق من صلاحية shifts.manage
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق من الرصيد الافتتاحي والجهاز
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'uuid' => ['nullable', 'uuid'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'device_id' => ['nullable', 'integer', 'exists:devices,id'],
            'opening_cash' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
            'client_created_at' => ['nullable', 'date'],
        ];
    }
}
