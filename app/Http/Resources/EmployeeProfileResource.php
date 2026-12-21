<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON لملف الموظف الشخصي والوظيفي (EmployeeProfileResource)
 * يُرجع كامل البيانات الرباعية، التواصل، الهوية/الجواز وحالة صلاحيتها، الصور، والراتب الأساسي.
 */
class EmployeeProfileResource extends JsonResource
{
    /**
     * تحويل نموذج ملف الموظف إلى مصفوفة JSON موحدة
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'store_id' => $this->store_id,
            'user_id' => $this->user_id,
            'full_name' => $this->full_name,
            'gender' => $this->gender,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'age' => $this->age !== null ? (int) $this->age : null,
            'personal_photo_path' => $this->personal_photo_path,
            'id_type' => $this->id_type,
            'id_number' => $this->id_number,
            'id_expiry_date' => $this->id_expiry_date?->toDateString(),
            'is_id_expired' => $this->isIdExpired(),
            'days_until_id_expiry' => $this->daysUntilIdExpiry(),
            'id_photo_path' => $this->id_photo_path,
            'base_salary' => (float) $this->base_salary,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
