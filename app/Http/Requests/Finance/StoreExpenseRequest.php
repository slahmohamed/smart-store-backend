<?php

namespace App\Http\Requests\Finance;

use App\Models\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * طلب التحقق من تسجيل مصروف تشغيلي (StoreExpenseRequest)
 */
class StoreExpenseRequest extends FormRequest
{
    /**
     * السماح بتمرير الطلب بعد التحقق من صلاحية expenses.manage
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق من حقول المصروف التشغيلي
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'uuid' => ['nullable', 'uuid'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            // نوع المصروف: شهري ثابت (fixed_monthly) أو يومي (daily)
            'expense_type' => ['nullable', 'string', 'in:fixed_monthly,daily'],
            'category_ar' => ['required', 'string', 'max:100'],
            'category_en' => ['nullable', 'string', 'max:100'],
            'title_ar' => ['required', 'string', 'max:180'],
            'title_en' => ['nullable', 'string', 'max:180'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => [
                'nullable',
                'string',
                Rule::in([
                    PaymentMethod::TYPE_CASH,
                    PaymentMethod::TYPE_BANK_TRANSFER,
                    PaymentMethod::TYPE_CARD,
                    PaymentMethod::TYPE_MOBILE_WALLET,
                ]),
            ],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'expense_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'receipt_path' => ['nullable', 'string', 'max:255'],
            'client_created_at' => ['nullable', 'date'],
        ];
    }
}
