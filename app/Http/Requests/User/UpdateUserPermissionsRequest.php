<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب التحقق من تحديث صلاحيات مستخدم محدد (UpdateUserPermissionsRequest - شاشة 17)
 * يطابق مفاتيح التبديل (Toggles) في شاشة صلاحيات المستخدم (نقطة البيع، التقارير، تعديل الأسعار...).
 */
class UpdateUserPermissionsRequest extends FormRequest
{
    /**
     * السماح بتمرير الطلب بعد التحقق من صلاحية users.manage
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق من قائمة الصلاحيات والدور
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role' => ['nullable', 'string', 'exists:roles,name'],
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ];
    }
}
