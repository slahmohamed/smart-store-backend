<?php

namespace App\Http\Requests\Employee;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب التحقق من بيانات حفظ/تحديث ملف الموظف الشخصي والوظيفي (UpsertEmployeeProfileRequest)
 * يتحقق من الاسم الرباعي (إجباري)، النوع، التواصل، العمر، بيانات الهوية/الجواز، الصور، والراتب الأساسي.
 */
class UpsertEmployeeProfileRequest extends FormRequest
{
    /**
     * تفويض الطلب للمستخدمين المصادق عليهم (يُفرض التحقق الصارم من الدور في المسار والمتحكم)
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * قواعد التحقق من حقول ملف الموظف ورفع الصورتين (multipart/form-data)
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:180'],
            'gender' => ['nullable', 'string', 'in:male,female'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'age' => ['nullable', 'integer', 'min:14', 'max:100'],
            'id_type' => ['nullable', 'string', 'in:national_id,passport'],
            'id_number' => ['nullable', 'string', 'max:80'],
            'id_expiry_date' => ['nullable', 'date'],
            'base_salary' => ['required', 'numeric', 'min:0'],
            'personal_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'id_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }
}
