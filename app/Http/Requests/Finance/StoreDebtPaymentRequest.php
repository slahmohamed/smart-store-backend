<?php

namespace App\Http\Requests\Finance;

use App\Models\DebtPayment;
use App\Models\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * طلب التحقق من سند تحصيل دين عميل أو سداد مستحق مورد (StoreDebtPaymentRequest)
 */
class StoreDebtPaymentRequest extends FormRequest
{
    /**
     * السماح بتمرير الطلب بعد التحقق من صلاحية debts.manage
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق من بيانات سند سداد الدين
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'uuid' => ['nullable', 'uuid'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'direction' => [
                'required',
                'string',
                Rule::in([
                    DebtPayment::DIRECTION_IN_FROM_CUSTOMER,
                    DebtPayment::DIRECTION_OUT_TO_SUPPLIER,
                ]),
            ],
            'payable_id' => ['required', 'integer', 'min:1'],
            'reference_sale_id' => ['nullable', 'integer', 'exists:sales,id'],
            'reference_purchase_id' => ['nullable', 'integer', 'exists:purchases,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => [
                'required',
                'string',
                Rule::in([
                    PaymentMethod::TYPE_CASH,
                    PaymentMethod::TYPE_BANK_TRANSFER,
                    PaymentMethod::TYPE_CARD,
                    PaymentMethod::TYPE_MOBILE_WALLET,
                ]),
            ],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'paid_at' => ['nullable', 'date'],
            'client_created_at' => ['nullable', 'date'],
        ];
    }
}
