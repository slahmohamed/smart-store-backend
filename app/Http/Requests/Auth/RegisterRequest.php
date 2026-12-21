<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب التحقق من إنشاء حساب ومتجر جديد (RegisterRequest - شاشة 1)
 * يتحقق من بيانات مالك المتجر واسم المتجر باللغتين مع تهيئة الفرع الرئيسي والإعدادات تلقائياً
 * ويرجع رسائل تحقق عربية واضحة لكل حقل.
 */
class RegisterRequest extends FormRequest
{
    /**
     * السماح للزوار بإنشاء حساب متجر جديد
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * توحيد الحقول المرسلة (تنظيف المسافات وتحويل البريد لأحرف صغيرة) قبل التحقق
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('email') && is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
        if ($this->has('phone') && is_string($this->input('phone'))) {
            $this->merge(['phone' => trim($this->input('phone')) ?: null]);
        }
    }

    /**
     * قواعد التحقق من حقول التسجيل
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'store_name_ar' => ['required', 'string', 'max:150'],
            'store_name_en' => ['nullable', 'string', 'max:150'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'country' => ['nullable', 'string', 'max:100'],
            'timezone' => ['nullable', 'string', 'max:60'],
            'currency_code' => ['nullable', 'string', 'max:10'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * رسائل التحقق العربية الواضحة في حال وجود خطأ في المدخلات
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        if (app()->getLocale() === 'en') {
            return [
                'store_name_ar.required' => 'Store name is required.',
                'name.required' => 'Owner name is required.',
                'email.required' => 'Email address is required.',
                'email.email' => 'Please enter a valid email address.',
                'email.unique' => 'This email address is already registered.',
                'password.required' => 'Password is required.',
                'password.min' => 'Password must be at least 6 characters.',
                'password.confirmed' => 'Password confirmation does not match.',
            ];
        }

        return [
            'store_name_ar.required' => 'يرجى إدخال اسم المتجر.',
            'name.required' => 'يرجى إدخال اسم المالك.',
            'email.required' => 'يرجى إدخال البريد الإلكتروني.',
            'email.email' => 'صيغة البريد الإلكتروني غير صحيحة (مثال: name@store.com).',
            'email.unique' => 'هذا البريد الإلكتروني مسجل مسبقاً، يرجى تسجيل الدخول أو استخدام بريد آخر.',
            'password.required' => 'يرجى إدخال كلمة المرور.',
            'password.min' => 'كلمة المرور يجب أن تكون 6 أحرف على الأقل.',
            'password.confirmed' => 'تأكيد كلمة المرور غير مطابق لكلمة المرور.',
        ];
    }
}
