<?php

namespace App\Services;

use App\Http\Resources\EmployeeProfileResource;
use App\Http\Resources\SalaryAdjustmentResource;
use App\Models\AuditLog;
use App\Models\EmployeeProfile;
use App\Models\SalaryAdjustment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * خدمة ملفات الموظفين وحساب الرواتب الشهرية (EmployeeSalaryService - HR Lite)
 * تتولى إدارة ملفات الموظفين ورفع صورهم الرسمية، تسجيل الخصومات والحوافز،
 * وحساب صافي الراتب المستحق شهرياً وفق المعادلة:
 * صافي الراتب = الراتب الأساسي + مجموع الحوافز - مجموع الخصومات.
 */
class EmployeeSalaryService
{
    /**
     * حفظ أو تحديث ملف الموظف الشخصي والوظيفي مع دعم رفع الصورة الشخصية وصورة الهوية/الجواز
     *
     * @param User $employee الموظف المستهدف
     * @param array<string, mixed> $data البيانات الموثقة من الطلب
     * @param UploadedFile|null $personalPhoto الصورة الشخصية (اختيارية)
     * @param UploadedFile|null $idPhoto صورة الهوية أو الجواز (اختيارية)
     * @return EmployeeProfile
     */
    public function upsertProfile(
        User $employee,
        array $data,
        ?UploadedFile $personalPhoto = null,
        ?UploadedFile $idPhoto = null
    ): EmployeeProfile {
        $existing = EmployeeProfile::query()
            ->where('user_id', $employee->id)
            ->first();

        $payload = [
            'store_id' => $employee->store_id,
            'user_id' => $employee->id,
            'full_name' => $data['full_name'] ?? $existing?->full_name ?? $employee->name,
            'gender' => $data['gender'] ?? $existing?->gender ?? EmployeeProfile::GENDER_MALE,
            'phone' => array_key_exists('phone', $data) ? $data['phone'] : ($existing?->phone ?? $employee->phone),
            'email' => array_key_exists('email', $data) ? $data['email'] : ($existing?->email ?? $employee->email),
            'address' => array_key_exists('address', $data) ? $data['address'] : $existing?->address,
            'age' => array_key_exists('age', $data) ? $data['age'] : $existing?->age,
            'id_type' => array_key_exists('id_type', $data) ? $data['id_type'] : $existing?->id_type,
            'id_number' => array_key_exists('id_number', $data) ? $data['id_number'] : $existing?->id_number,
            'id_expiry_date' => array_key_exists('id_expiry_date', $data) ? $data['id_expiry_date'] : $existing?->id_expiry_date,
            'base_salary' => array_key_exists('base_salary', $data)
                ? (float) $data['base_salary']
                : (float) ($existing?->base_salary ?? 0),
        ];

        $storageDir = 'employees/store_' . $employee->store_id;

        // رفع الصورة الشخصية واستبدال القديمة إن وُجدت
        if ($personalPhoto !== null) {
            if (!empty($existing?->personal_photo_path)) {
                $oldRelative = ltrim(str_replace('/storage/', '', $existing->personal_photo_path), '/');
                Storage::disk('public')->delete($oldRelative);
            }
            $storedPersonal = $personalPhoto->store($storageDir, 'public');
            $payload['personal_photo_path'] = '/storage/' . $storedPersonal;
        }

        // رفع صورة الهوية أو جواز السفر واستبدال القديمة إن وُجدت
        if ($idPhoto !== null) {
            if (!empty($existing?->id_photo_path)) {
                $oldRelative = ltrim(str_replace('/storage/', '', $existing->id_photo_path), '/');
                Storage::disk('public')->delete($oldRelative);
            }
            $storedId = $idPhoto->store($storageDir, 'public');
            $payload['id_photo_path'] = '/storage/' . $storedId;
        }

        $profile = EmployeeProfile::query()->updateOrCreate(
            ['user_id' => $employee->id],
            $payload
        );

        // تحديث مسار الصورة الشخصية في حساب المستخدم الأساسي إن تم رفعها
        if (!empty($payload['personal_photo_path'])) {
            $employee->update(['avatar_path' => $payload['personal_photo_path']]);
        }

        AuditLog::record(
            action: $existing ? 'employee_profile_updated' : 'employee_profile_created',
            auditable: $profile,
            newValues: [
                'user_id' => $employee->id,
                'full_name' => $profile->full_name,
                'base_salary' => (float) $profile->base_salary,
                'id_type' => $profile->id_type,
            ]
        );

        return $profile->fresh();
    }

    /**
     * تسجيل حركة راتب جديدة (حافز/مكافأة أو خصم: فرق درج، سلفية، دين، أخرى)
     *
     * @param User $employee الموظف المستهدف
     * @param User $actor المدير أو المالك الذي سجل الحركة
     * @param array<string, mixed> $data بيانات الحركة الموثقة
     * @return SalaryAdjustment
     */
    public function recordAdjustment(User $employee, User $actor, array $data): SalaryAdjustment
    {
        $adjustmentDate = !empty($data['adjustment_date'])
            ? Carbon::parse((string) $data['adjustment_date'])
            : now();

        // اشتقاق شهر المحاسبة (YYYY-MM) بدقة من تاريخ الحركة إذا لم يُمرر صراحة
        $monthYear = !empty($data['month_year'])
            ? (string) $data['month_year']
            : $adjustmentDate->format('Y-m');

        $adjustment = SalaryAdjustment::query()->create([
            'store_id' => $employee->store_id,
            'user_id' => $employee->id,
            'created_by' => $actor->id,
            'type' => (string) $data['type'],
            'category' => (string) $data['category'],
            'amount' => round((float) $data['amount'], 2),
            'reason' => trim((string) $data['reason']),
            'adjustment_date' => $adjustmentDate->toDateString(),
            'month_year' => $monthYear,
        ]);

        AuditLog::record(
            action: 'salary_adjustment_recorded',
            auditable: $adjustment,
            newValues: [
                'employee_id' => $employee->id,
                'type' => $adjustment->type,
                'category' => $adjustment->category,
                'amount' => (float) $adjustment->amount,
                'month_year' => $adjustment->month_year,
                'reason' => $adjustment->reason,
            ]
        );

        return $adjustment->load(['creator:id,name', 'employee:id,name']);
    }

    /**
     * حساب ملخص راتب موظف محدد لشهر معيّن (YYYY-MM)
     * المعادلة المالية المعتمدة:
     * صافي الراتب المستحق = الراتب الأساسي + مجموع الحوافز - مجموع الخصومات
     *
     * @param User $employee الموظف المطلوب حساب كشفه
     * @param string|null $monthYear الشهر بصيغة YYYY-MM (افتراضياً الشهر الحالي)
     * @return array<string, mixed>
     */
    public function getMonthlySalarySummary(User $employee, ?string $monthYear = null): array
    {
        $resolvedMonth = ($monthYear !== null && preg_match('/^\d{4}-\d{2}$/', $monthYear) === 1)
            ? $monthYear
            : now()->format('Y-m');

        $employee->loadMissing(['employeeProfile', 'roles', 'branch']);
        $profile = $employee->employeeProfile;
        $baseSalary = round((float) ($profile?->base_salary ?? 0.0), 2);

        $adjustments = SalaryAdjustment::query()
            ->with('creator:id,name')
            ->where('user_id', $employee->id)
            ->where('month_year', $resolvedMonth)
            ->orderByDesc('adjustment_date')
            ->orderByDesc('id')
            ->get();

        // جمع الحوافز والخصومات بدقة مالية
        $totalBonuses = round(
            (float) $adjustments
                ->where('type', SalaryAdjustment::TYPE_BONUS)
                ->sum('amount'),
            2
        );

        $totalDeductions = round(
            (float) $adjustments
                ->where('type', SalaryAdjustment::TYPE_DEDUCTION)
                ->sum('amount'),
            2
        );

        // معادلة صافي الراتب المستحق نهاية الشهر
        $netSalary = round($baseSalary + $totalBonuses - $totalDeductions, 2);

        return [
            'month_year' => $resolvedMonth,
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'full_name' => $profile?->full_name ?? $employee->name,
                'email' => $employee->email,
                'phone' => $profile?->phone ?? $employee->phone,
                'roles' => $employee->getRoleNames()->values(),
                'branch_name' => $employee->branch?->name,
            ],
            'profile' => $profile ? (new EmployeeProfileResource($profile))->resolve() : null,
            'base_salary' => $baseSalary,
            'total_bonuses' => $totalBonuses,
            'total_deductions' => $totalDeductions,
            'net_salary' => $netSalary,
            'adjustments_count' => $adjustments->count(),
            'adjustments' => SalaryAdjustmentResource::collection($adjustments)->resolve(),
        ];
    }
}
