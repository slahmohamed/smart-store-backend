<?php

namespace App\Http\Requests\Employee;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب التحقق من تسجيل حركة راتب جديدة (StoreSalaryAdjustmentRequest)
 * يتحقق من نوع الحركة (bonus / deduction)، التصنيف، المبلغ الموجب، والسبب الإجباري.
 */
class StoreSalaryAdjustmentRequest extends FormRequest
{
    /**
     * تفويض الطلب للمستخدمين المصادق عليهم (يُفرض التحقق الصارم من دور owner أو manager)
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * قواعد التحقق من حقول الخصم أو الحافز
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:bonus,deduction'],
            'category' => ['required', 'string', 'in:cash_shortage,advance,debt,incentive,other'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'min:2', 'max:1000'],
            'adjustment_date' => ['nullable', 'date'],
            'month_year' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
        ];
    }
}
