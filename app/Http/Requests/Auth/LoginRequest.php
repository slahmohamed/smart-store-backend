<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب التحقق من بيانات تسجيل الدخول (LoginRequest - شاشة 1)
 * يقبل البريد الإلكتروني أو رقم الهاتف في حقل login أو email مع كلمة المرور واسم الجهاز.
 */
class LoginRequest extends FormRequest
{
    /**
     * السماح لأي زائر بإرسال طلب تسجيل الدخول
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق من حقول تسجيل الدخول
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'login' => ['required_without:email', 'nullable', 'string', 'max:150'],
            'email' => ['required_without:login', 'nullable', 'string', 'max:150'],
            'password' => ['required', 'string', 'min:6'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'device_code' => ['nullable', 'string', 'max:20'],
            'platform' => ['nullable', 'string', 'in:android,ios,web,desktop'],
        ];
    }
}
