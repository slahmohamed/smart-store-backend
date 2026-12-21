<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\StoreSalaryAdjustmentRequest;
use App\Http\Requests\Employee\UpsertEmployeeProfileRequest;
use App\Http\Resources\EmployeeProfileResource;
use App\Http\Resources\SalaryAdjustmentResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\EmployeeSalaryService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم ملفات الموظفين والرواتب (EmployeeController - HR Lite)
 * يوفر واجهات إدارة الملف الشخصي والوظيفي للموظف، تسجيل الخصومات والحوافز الشهرية
 * (متاحة حصرياً للمالك والمدير)، وواجهة "راتبي وحسابي" (GET /api/my-salary)
 * التي تتيح لكل موظف أو كاشير مراجعة راتبه وحركاته الخاصة فقط مع منع الوصول لبيانات الآخرين برمز 403.
 */
class EmployeeController extends Controller
{
    use ApiResponse;

    /**
     * حقن خدمة الموظفين والرواتب
     */
    public function __construct(
        private readonly EmployeeSalaryService $employeeSalaryService
    ) {
    }

    /**
     * التحقق مما إذا كان المستخدم يملك صلاحية إدارة ملفات ورواتب الموظفين (المالك أو المدير)
     *
     * @param User $authUser
     * @return bool
     */
    private function canManageEmployees(User $authUser): bool
    {
        return $authUser->hasAnyRole(['owner', 'manager']) || $authUser->can('employees.manage');
    }

    /**
     * عرض قائمة موظفي المتجر مع ملفاتهم الوظيفية (للمالك والمدير)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $authUser = $request->user();
        if (!$this->canManageEmployees($authUser)) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'You do not have permission to view employees.'
                    : 'ليس لديك الصلاحية الكافية لعرض ملفات الموظفين.',
                403
            );
        }

        $search = trim((string) $request->query('search', ''));
        $employees = User::query()
            ->with(['branch', 'roles', 'employeeProfile'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhereHas('employeeProfile', fn ($p) => $p->where('full_name', 'like', "%{$search}%"));
                });
            })
            ->latest('id')
            ->get();

        return $this->successResponse(UserResource::collection($employees));
    }

    /**
     * عرض ملف موظف محدد (GET /api/employees/{user}/profile)
     * مسموح للمالك والمدير، أو للموظف نفسه للاطلاع على ملفه فقط؛ ويُمنع الوصول لملفات الآخرين بـ 403.
     *
     * @param Request $request
     * @param User $user
     * @return JsonResponse
     */
    public function showProfile(Request $request, User $user): JsonResponse
    {
        $authUser = $request->user();
        if ($authUser->id !== $user->id && !$this->canManageEmployees($authUser)) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'You are not allowed to access another employee profile.'
                    : 'ليس لديك الصلاحية الكافية للاطلاع على ملف موظف آخر.',
                403
            );
        }

        $user->load(['employeeProfile', 'roles', 'branch']);

        return $this->successResponse([
            'user' => new UserResource($user),
            'profile' => $user->employeeProfile ? new EmployeeProfileResource($user->employeeProfile) : null,
        ]);
    }

    /**
     * إنشاء أو تحديث ملف موظف (POST/PUT /api/employees/{user}/profile)
     * يدعم رفع الصورة الشخصية وصورة الهوية/الجواز بصيغة multipart/form-data.
     * متاح حصرياً للمالك والمدير.
     *
     * @param UpsertEmployeeProfileRequest $request
     * @param User $user
     * @return JsonResponse
     */
    public function upsertProfile(UpsertEmployeeProfileRequest $request, User $user): JsonResponse
    {
        $authUser = $request->user();
        if (!$this->canManageEmployees($authUser)) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'Only owners and managers can edit employee profiles.'
                    : 'تعديل ملفات الموظفين متاح للمالك والمدير فقط.',
                403
            );
        }

        $profile = $this->employeeSalaryService->upsertProfile(
            employee: $user,
            data: $request->validated(),
            personalPhoto: $request->file('personal_photo'),
            idPhoto: $request->file('id_photo')
        );

        return $this->successResponse(
            new EmployeeProfileResource($profile),
            app()->getLocale() === 'en'
                ? 'Employee profile saved successfully.'
                : 'تم حفظ ملف الموظف بنجاح.'
        );
    }

    /**
     * جلب ملخص الراتب الشهري لموظف محدد (GET /api/employees/{user}/salary-summary?month=YYYY-MM)
     * متاح حصرياً للمالك والمدير؛ ويُمنع الكاشير أو أي موظف آخر من كشف رواتب زملائه برمز 403.
     *
     * @param Request $request
     * @param User $user
     * @return JsonResponse
     */
    public function salarySummary(Request $request, User $user): JsonResponse
    {
        $authUser = $request->user();
        if (!$this->canManageEmployees($authUser)) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'You do not have permission to view other employees salaries.'
                    : 'ليس لديك الصلاحية الكافية للاطلاع على رواتب الموظفين الآخرين.',
                403
            );
        }

        $month = $request->query('month');
        $summary = $this->employeeSalaryService->getMonthlySalarySummary(
            employee: $user,
            monthYear: is_string($month) ? $month : null
        );

        return $this->successResponse($summary);
    }

    /**
     * إضافة حركة راتب جديدة (خصم أو حافز) لموظف محدد (POST /api/employees/{user}/salary-adjustments)
     * متاح حصرياً للمالك والمدير مع إرجاع 403 لأي دور آخر.
     *
     * @param StoreSalaryAdjustmentRequest $request
     * @param User $user
     * @return JsonResponse
     */
    public function storeAdjustment(StoreSalaryAdjustmentRequest $request, User $user): JsonResponse
    {
        $authUser = $request->user();
        if (!$this->canManageEmployees($authUser)) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'Only owners and managers can add salary bonuses or deductions.'
                    : 'إضافة الخصومات والحوافز متاحة للمالك والمدير فقط.',
                403
            );
        }

        $adjustment = $this->employeeSalaryService->recordAdjustment(
            employee: $user,
            actor: $authUser,
            data: $request->validated()
        );

        return $this->createdResponse(
            new SalaryAdjustmentResource($adjustment),
            app()->getLocale() === 'en'
                ? 'Salary adjustment recorded successfully.'
                : 'تم تسجيل حركة الراتب بنجاح.'
        );
    }

    /**
     * عرض الراتب الشخصي وسجل الحركات للموظف/الكاشير الحالي فقط (GET /api/my-salary?month=YYYY-MM)
     * مخصص للقراءة فقط ويعزل البيانات تلقائياً بحيث يرى المستخدم المسجل دخوله راتبه الخاص فقط.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function mySalary(Request $request): JsonResponse
    {
        $month = $request->query('month');
        $summary = $this->employeeSalaryService->getMonthlySalarySummary(
            employee: $request->user(),
            monthYear: is_string($month) ? $month : null
        );

        return $this->successResponse($summary);
    }
}
