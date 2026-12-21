<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserPermissionsRequest;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\PlanQuotaService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * متحكم المستخدمين والصلاحيات (UserController - شاشة 16 المستخدمون وشاشة 17 صلاحيات المستخدم)
 * يدير موظفي المتجر المعزولين بـ store_id، وتفعيل/إيقاف الحسابات، وتخصيص مفاتيح الصلاحيات عبر Spatie.
 */
class UserController extends Controller
{
    use ApiResponse;

    /**
     * حقن خدمة التحقق من حصص وحدود باقة المتجر
     */
    public function __construct(
        protected PlanQuotaService $planQuotaService
    ) {}

    /**
     * عرض قائمة موظفي المتجر مع أدوارهم وحالة نشاطهم (شاشة 16)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $users = User::query()
            ->with(['branch', 'roles', 'employeeProfile'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->get();

        return $this->successResponse(UserResource::collection($users));
    }

    /**
     * إضافة موظف جديد إلى المتجر مع تحديد دوره وصلاحياته
     *
     * @param StoreUserRequest $request
     * @return JsonResponse
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $data = $request->validated();
        $authUser = $request->user();

        // التحقق التلقائي من حد المستخدمين المسموح به في باقة المتجر قبل إضافة موظف جديد
        $this->planQuotaService->assertCanCreateUser((int) $authUser->store_id);

        $user = User::query()->create([
            'store_id' => $authUser->store_id,
            'branch_id' => $data['branch_id'] ?? $authUser->branch_id,
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make((string) $data['password']),
            'locale' => $data['locale'] ?? 'ar',
            'is_active' => $data['is_active'] ?? true,
        ]);

        $user->syncRoles([$data['role']]);
        if (!empty($data['permissions'])) {
            $user->syncPermissions($data['permissions']);
        }

        AuditLog::record(
            action: 'user_created',
            auditable: $user,
            newValues: ['name' => $user->name, 'email' => $user->email, 'role' => $data['role']]
        );

        return $this->createdResponse(new UserResource($user->load(['branch', 'roles'])));
    }

    /**
     * تعديل بيانات موظف أو تفعيل/إيقاف حسابه
     *
     * @param Request $request
     * @param User $user
     * @return JsonResponse
     */
    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'name' => ['sometimes', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:8'],
            'locale' => ['sometimes', 'string', 'in:ar,en'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (!empty($validated['password'])) {
            $validated['password'] = Hash::make((string) $validated['password']);
        } else {
            unset($validated['password']);
        }

        $user->update($validated);

        return $this->successResponse(new UserResource($user->load(['branch', 'roles'])));
    }

    /**
     * جلب قائمة جميع الأدوار الأربعة القياسية والصلاحيات المتاحة في النظام (GET /api/roles و /api/users/roles-permissions)
     * يضمن وجود الأدوار الأساسية (owner, manager, accountant, cashier) بصيغة JSON واضحة مع مسمياتها العربية والإنجليزية.
     *
     * @return JsonResponse
     */
    public function rolesAndPermissions(): JsonResponse
    {
        $roleLabels = [
            'owner' => ['ar' => 'مالك المتجر', 'en' => 'Store Owner'],
            'manager' => ['ar' => 'مدير فرع', 'en' => 'Branch Manager'],
            'accountant' => ['ar' => 'محاسب', 'en' => 'Accountant'],
            'cashier' => ['ar' => 'كاشير', 'en' => 'Cashier'],
            'inventory_clerk' => ['ar' => 'أمين مخزن', 'en' => 'Inventory Clerk'],
        ];

        $roles = Role::query()
            ->with('permissions:id,name')
            ->orderBy('id')
            ->get()
            ->map(fn ($r): array => [
                'id' => $r->id,
                'name' => $r->name,
                'label_ar' => $roleLabels[$r->name]['ar'] ?? $r->name,
                'label_en' => $roleLabels[$r->name]['en'] ?? $r->name,
                'permissions' => $r->permissions->pluck('name')->values()->all(),
            ])
            ->values();

        return $this->successResponse([
            'roles' => $roles,
            'permissions' => Permission::query()->orderBy('name')->pluck('name')->values(),
        ]);
    }

    /**
     * تحديث صلاحيات موظف محدد وحفظ التغييرات مع التوثيق في سجل التدقيق (شاشة 17)
     *
     * @param UpdateUserPermissionsRequest $request
     * @param User $user
     * @return JsonResponse
     */
    public function updatePermissions(UpdateUserPermissionsRequest $request, User $user): JsonResponse
    {
        $oldPermissions = $user->getAllPermissions()->pluck('name')->values()->all();
        $data = $request->validated();

        if (!empty($data['role'])) {
            $user->syncRoles([$data['role']]);
        }

        $user->syncPermissions($data['permissions']);

        AuditLog::record(
            action: 'user_permissions_updated',
            auditable: $user,
            oldValues: ['permissions' => $oldPermissions],
            newValues: ['permissions' => $data['permissions'], 'role' => $data['role'] ?? null]
        );

        return $this->successResponse(
            new UserResource($user->load(['branch', 'roles'])),
            app()->getLocale() === 'en' ? 'Permissions updated successfully.' : 'تم حفظ صلاحيات المستخدم بنجاح.'
        );
    }

    /**
     * حذف موظف بشكل ناعم مع منع المستخدم من حذف نفسه
     *
     * @param Request $request
     * @param User $user
     * @return JsonResponse
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()->id === $user->id) {
            return $this->errorResponse(
                app()->getLocale() === 'en' ? 'You cannot delete your own account.' : 'لا يمكنك حذف حسابك الشخصي.',
                422
            );
        }

        $user->delete();

        return $this->successResponse(null);
    }
}
