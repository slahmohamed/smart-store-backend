<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON للمستخدم (UserResource - الشاشات 1 و 16 و 17)
 * يعرض بيانات المستخدم مع الأدوار والصلاحيات الفعّالة (Spatie) دون كشف كلمة المرور.
 */
class UserResource extends JsonResource
{
    /**
     * تحويل نموذج المستخدم إلى مصفوفة JSON
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'store_id' => $this->store_id,
            'branch_id' => $this->branch_id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'locale' => $this->locale,
            'avatar_path' => $this->avatar_path,
            'biometric_enabled' => (bool) $this->biometric_enabled,
            'is_active' => (bool) $this->is_active,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')->values(), fn () => $this->getRoleNames()->values()),
            'permissions' => $this->getAllPermissions()->pluck('name')->values(),
            'enabled_features' => $this->whenLoaded('store', fn () => $this->store ? $this->store->resolvedFeatures() : []),
            'branch' => $this->whenLoaded('branch', fn () => $this->branch ? new BranchResource($this->branch) : null),
            'store' => $this->whenLoaded('store', fn () => $this->store ? new StoreResource($this->store) : null),
            'employee_profile' => $this->whenLoaded(
                'employeeProfile',
                fn () => $this->employeeProfile ? new EmployeeProfileResource($this->employeeProfile) : null
            ),
        ];
    }
}
