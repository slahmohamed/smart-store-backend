<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب التحقق من إنشاء موظف/مستخدم جديد داخل المتجر (StoreUserRequest - شاشة 16)
 */
class StoreUserRequest extends FormRequest
{
    /**
     * السماح بتمرير الطلب بعد التحقق من صلاحية users.manage
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق من بيانات المستخدم والدور والصلاحيات الممنوحة
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8'],
            'locale' => ['nullable', 'string', 'in:ar,en'],
            'role' => ['required', 'string', 'exists:roles,name'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
