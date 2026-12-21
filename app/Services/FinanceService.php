<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\DebtPayment;
use App\Models\Expense;
use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Supplier;
use App\Models\User;
use App\Traits\HasOfflineSync;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * خدمة العمليات المالية المساندة (FinanceService)
 * تدير فتح وإغلاق الورديات (shifts)، سداد وتحصيل الديون للعملاء والموردين (debt_payments)،
 * والمصروفات التشغيلية (expenses) مع حماية كاملة بـ DB::transaction و lockForUpdate() ومنع التكرار بـ UUID.
 */
class FinanceService
{
    /**
     * فتح وردية كاشير جديدة مع التحقق من عدم وجود وردية مفتوحة مسبقاً لنفس المستخدم في الفرع
     *
     * @param array<string, mixed> $data بيانات فتح الوردية (الرصيد الافتتاحي، الجهاز، ملاحظات)
     * @param User $user المستخدم الكاشير
     * @return Shift الوردية المفتوحة
     */
    public function openShift(array $data, User $user): Shift
    {
        if (!empty($data['uuid'])) {
            $existing = Shift::query()->where('uuid', $data['uuid'])->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($data, $user): Shift {
            $branchId = (int) ($data['branch_id'] ?? $user->branch_id);

            // منع فتح ورديتين متزامنتين لنفس المستخدم في نفس الفرع
            $openShift = Shift::query()
                ->where('branch_id', $branchId)
                ->where('user_id', $user->id)
                ->where('status', Shift::STATUS_OPEN)
                ->lockForUpdate()
                ->first();

            if ($openShift !== null) {
                throw new DomainException(
                    app()->getLocale() === 'en'
                        ? 'You already have an open shift in this branch.'
                        : 'لديك وردية مفتوحة بالفعل في هذا الفرع، يرجى إغلاقها أولاً.'
                );
            }

            $openingCash = round((float) ($data['opening_cash'] ?? 0), 2);
            $clientCreatedAt = !empty($data['client_created_at']) ? Carbon::parse($data['client_created_at']) : now();
            $syncedAt = now();

            $shiftNumber = $data['shift_number'] ?? sprintf(
                'SH-BR%02d-%05d',
                $branchId,
                Shift::query()->where('branch_id', $branchId)->count() + 1
            );

            $shift = Shift::query()->create([
                'uuid' => $data['uuid'] ?? null,
                'store_id' => $user->store_id,
                'branch_id' => $branchId,
                'device_id' => $data['device_id'] ?? null,
                'user_id' => $user->id,
                'shift_number' => $shiftNumber,
                'status' => Shift::STATUS_OPEN,
                'opening_cash' => $openingCash,
                'expected_cash' => $openingCash,
                'opened_at' => $data['opened_at'] ?? $clientCreatedAt,
                'notes' => $data['notes'] ?? null,
                'client_created_at' => $clientCreatedAt,
                'synced_at' => $syncedAt,
                'clock_drift_seconds' => HasOfflineSync::calculateClockDriftSeconds($clientCreatedAt, $syncedAt),
            ]);

            AuditLog::record(
                action: 'shift_opened',
                auditable: $shift,
                newValues: ['shift_number' => $shiftNumber, 'opening_cash' => $openingCash],
                storeId: $user->store_id,
                branchId: $branchId,
                userId: $user->id
            );

            return $shift->load(['user', 'branch', 'device']);
        });
    }

    /**
     * إغلاق وردية مفتوحة ومطابقة النقدية الفعلية مع النقدية المتوقعة لحساب العجز أو الفائض
     *
     * @param Shift $shift الوردية المستهدفة
     * @param array<string, mixed> $data النقدية الفعلية المجردة والملاحظات
     * @param User $user المستخدم المنفذ للإغلاق
     * @return Shift الوردية بعد الإغلاق
     */
    public function closeShift(Shift $shift, array $data, User $user): Shift
    {
        return DB::transaction(function () use ($shift, $data, $user): Shift {
            $lockedShift = Shift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();

            if ($lockedShift->status !== Shift::STATUS_OPEN) {
                throw new DomainException(
                    app()->getLocale() === 'en'
                        ? 'This shift is already closed.'
                        : 'هذه الوردية مغلقة مسبقاً.'
                );
            }

            $expectedCash = $lockedShift->computeExpectedCash();
            $actualCash = round((float) $data['actual_cash'], 2);
            // الفرق الموجب يعني فائض، والسالب يعني عجز في الصندوق
            $difference = round($actualCash - $expectedCash, 2);

            $lockedShift->update([
                'status' => Shift::STATUS_CLOSED,
                'expected_cash' => $expectedCash,
                'actual_cash' => $actualCash,
                'cash_difference' => $difference,
                'closed_at' => $data['closed_at'] ?? now(),
                'notes' => $data['notes'] ?? $lockedShift->notes,
            ]);

            AuditLog::record(
                action: 'shift_closed',
                auditable: $lockedShift,
                oldValues: ['status' => Shift::STATUS_OPEN],
                newValues: [
                    'status' => Shift::STATUS_CLOSED,
                    'expected_cash' => $expectedCash,
                    'actual_cash' => $actualCash,
                    'cash_difference' => $difference,
                ],
                storeId: $user->store_id,
                branchId: $lockedShift->branch_id,
                userId: $user->id
            );

            // تشغيل محرك توزيع السيولة اليومية تلقائياً عند إغلاق الوردية
            app(FinancialIntelligenceService::class)->recordDailyLiquiditySummaryAlert(
                (int) $user->store_id,
                (int) $lockedShift->branch_id
            );

            return $lockedShift->load(['user', 'branch', 'device']);
        });
    }

    /**
     * تسجيل سند تحصيل دين من عميل أو سند سداد مستحقات لمورد مع تحديث الرصيد والوردية
     *
     * @param array<string, mixed> $data بيانات السند (الطرف، الاتجاه، المبلغ، وسيلة الدفع)
     * @param User $user المستخدم المنفذ
     * @return DebtPayment سند السداد المسجل
     */
    public function recordDebtPayment(array $data, User $user): DebtPayment
    {
        if (!empty($data['uuid'])) {
            $existing = DebtPayment::query()->with(['payable', 'user'])->where('uuid', $data['uuid'])->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($data, $user): DebtPayment {
            $branchId = (int) ($data['branch_id'] ?? $user->branch_id);
            $direction = (string) $data['direction'];
            $amount = round((float) $data['amount'], 2);
            $paymentMethod = (string) ($data['payment_method'] ?? PaymentMethod::TYPE_CASH);
            $clientCreatedAt = !empty($data['client_created_at']) ? Carbon::parse($data['client_created_at']) : now();
            $syncedAt = now();

            // تحديد الطرف (عميل أو مورد) مع قفل سجله لتحديث الرصيد بأمان
            if ($direction === DebtPayment::DIRECTION_IN_FROM_CUSTOMER) {
                $payable = Customer::query()->whereKey($data['payable_id'])->lockForUpdate()->firstOrFail();
                $payableType = Customer::class;
            } else {
                $payable = Supplier::query()->whereKey($data['payable_id'])->lockForUpdate()->firstOrFail();
                $payableType = Supplier::class;
            }

            $balanceBefore = round((float) $payable->current_balance, 2);
            if ($amount > $balanceBefore && $balanceBefore > 0) {
                // تحذير: السماح بالسداد حتى الرصيد المستحق فقط لمنع الرصيد السالب الخاطئ
                throw new DomainException(
                    app()->getLocale() === 'en'
                        ? "Payment amount ({$amount}) exceeds current balance ({$balanceBefore})."
                        : "مبلغ السداد ({$amount}) يتجاوز الرصيد المستحق الحالي ({$balanceBefore})."
                );
            }

            $balanceAfter = round(max(0, $balanceBefore - $amount), 2);
            $payable->update(['current_balance' => $balanceAfter]);

            // تحديث حالة الفاتورة المرجعية إن وُجدت
            if (!empty($data['reference_sale_id'])) {
                $sale = Sale::query()->whereKey($data['reference_sale_id'])->lockForUpdate()->first();
                if ($sale !== null) {
                    $newPaid = round((float) $sale->paid_amount + $amount, 2);
                    $newRemaining = round(max(0, (float) $sale->total_amount - $newPaid), 2);
                    $sale->update([
                        'paid_amount' => $newPaid,
                        'remaining_amount' => $newRemaining,
                        'payment_status' => $newRemaining <= 0 ? Sale::PAYMENT_PAID : Sale::PAYMENT_PARTIAL,
                    ]);
                }
            }

            if (!empty($data['reference_purchase_id'])) {
                $purchase = Purchase::query()->whereKey($data['reference_purchase_id'])->lockForUpdate()->first();
                if ($purchase !== null) {
                    $newPaid = round((float) $purchase->paid_amount + $amount, 2);
                    $newRemaining = round(max(0, (float) $purchase->total_amount - $newPaid), 2);
                    $purchase->update([
                        'paid_amount' => $newPaid,
                        'remaining_amount' => $newRemaining,
                        'payment_status' => $newRemaining <= 0 ? Purchase::PAYMENT_PAID : Purchase::PAYMENT_PARTIAL,
                    ]);
                }
            }

            // ربط وتحديث الوردية النشطة في حالة التحصيل النقدي
            $shift = Shift::query()
                ->where('branch_id', $branchId)
                ->where('user_id', $user->id)
                ->where('status', Shift::STATUS_OPEN)
                ->lockForUpdate()
                ->latest('id')
                ->first();

            $debtPayment = DebtPayment::query()->create([
                'uuid' => $data['uuid'] ?? null,
                'store_id' => $user->store_id,
                'branch_id' => $branchId,
                'shift_id' => $data['shift_id'] ?? $shift?->id,
                'user_id' => $user->id,
                'payable_type' => $payableType,
                'payable_id' => $payable->id,
                'reference_sale_id' => $data['reference_sale_id'] ?? null,
                'reference_purchase_id' => $data['reference_purchase_id'] ?? null,
                'direction' => $direction,
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'payment_method' => $paymentMethod,
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'paid_at' => $data['paid_at'] ?? $clientCreatedAt,
                'client_created_at' => $clientCreatedAt,
                'synced_at' => $syncedAt,
                'clock_drift_seconds' => HasOfflineSync::calculateClockDriftSeconds($clientCreatedAt, $syncedAt),
            ]);

            if ($shift !== null && $paymentMethod === PaymentMethod::TYPE_CASH) {
                if ($direction === DebtPayment::DIRECTION_IN_FROM_CUSTOMER) {
                    $shift->total_debt_collections = round((float) $shift->total_debt_collections + $amount, 2);
                } else {
                    $shift->total_expenses = round((float) $shift->total_expenses + $amount, 2);
                }
                $shift->expected_cash = $shift->computeExpectedCash();
                $shift->save();
            }

            AuditLog::record(
                action: 'debt_payment_recorded',
                auditable: $debtPayment,
                oldValues: ['balance' => $balanceBefore],
                newValues: ['balance' => $balanceAfter, 'amount' => $amount, 'direction' => $direction],
                storeId: $user->store_id,
                branchId: $branchId,
                userId: $user->id
            );

            return $debtPayment->load(['payable', 'user', 'branch']);
        });
    }

    /**
     * تسجيل مصروف تشغيلي جديد وتحديث نقدية الوردية النشطة إذا كان الصرف نقداً
     *
     * @param array<string, mixed> $data بيانات المصروف
     * @param User $user المستخدم المسجل
     * @return Expense المصروف المسجل
     */
    public function recordExpense(array $data, User $user): Expense
    {
        if (!empty($data['uuid'])) {
            $existing = Expense::query()->where('uuid', $data['uuid'])->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($data, $user): Expense {
            $branchId = (int) ($data['branch_id'] ?? $user->branch_id);
            $amount = round((float) $data['amount'], 2);
            $paymentMethod = (string) ($data['payment_method'] ?? PaymentMethod::TYPE_CASH);
            $clientCreatedAt = !empty($data['client_created_at']) ? Carbon::parse($data['client_created_at']) : now();
            $syncedAt = now();

            $shift = Shift::query()
                ->where('branch_id', $branchId)
                ->where('user_id', $user->id)
                ->where('status', Shift::STATUS_OPEN)
                ->lockForUpdate()
                ->latest('id')
                ->first();

            $expense = Expense::query()->create([
                'uuid' => $data['uuid'] ?? null,
                'store_id' => $user->store_id,
                'branch_id' => $branchId,
                'shift_id' => $data['shift_id'] ?? $shift?->id,
                'user_id' => $user->id,
                'expense_type' => $data['expense_type'] ?? Expense::TYPE_DAILY,
                'category_ar' => $data['category_ar'],
                'category_en' => $data['category_en'] ?? $data['category_ar'],
                'title_ar' => $data['title_ar'],
                'title_en' => $data['title_en'] ?? $data['title_ar'],
                'amount' => $amount,
                'payment_method' => $paymentMethod,
                'reference_number' => $data['reference_number'] ?? null,
                'expense_date' => $data['expense_date'] ?? now()->toDateString(),
                'notes' => $data['notes'] ?? null,
                'receipt_path' => $data['receipt_path'] ?? null,
                'client_created_at' => $clientCreatedAt,
                'synced_at' => $syncedAt,
                'clock_drift_seconds' => HasOfflineSync::calculateClockDriftSeconds($clientCreatedAt, $syncedAt),
            ]);

            if ($shift !== null && $paymentMethod === PaymentMethod::TYPE_CASH) {
                $shift->total_expenses = round((float) $shift->total_expenses + $amount, 2);
                $shift->expected_cash = $shift->computeExpectedCash();
                $shift->save();
            }

            AuditLog::record(
                action: 'expense_recorded',
                auditable: $expense,
                newValues: ['title_ar' => $expense->title_ar, 'amount' => $amount],
                storeId: $user->store_id,
                branchId: $branchId,
                userId: $user->id
            );

            return $expense->load(['user', 'branch']);
        });
    }
}
