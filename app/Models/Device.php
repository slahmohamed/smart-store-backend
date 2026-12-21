<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * نموذج الجهاز / نقطة البيع (Device)
 * يضبط ترقيم الفواتير التسلسلي الفريد لكل فرع وجهاز (مثل BR01-POS01-000001)
 * باستخدام قفل الصفوف lockForUpdate() داخل معاملة قاعدة بيانات لمنع أي تداخل في الأرقام،
 * كما يرصد آخر وقت مزامنة وفارق توقيت ساعة الجهاز.
 */
class Device extends Model
{
    use BelongsToStore;
    use HasFactory;
    use HasOfflineSync;
    use SoftDeletes;

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'store_id',
        'branch_id',
        'device_code',
        'name',
        'platform',
        'last_invoice_sequence',
        'last_synced_at',
        'last_clock_drift_seconds',
        'is_active',
    ];

    /**
     * تحويل أنواع البيانات
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_invoice_sequence' => 'integer',
            'last_synced_at' => 'datetime',
            'last_clock_drift_seconds' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * الفرع المرتبط به هذا الجهاز
     *
     * @return BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * الفواتير الصادرة من هذا الجهاز
     *
     * @return HasMany
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'device_id');
    }

    /**
     * الورديات المفتوحة على هذا الجهاز
     *
     * @return HasMany
     */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class, 'device_id');
    }

    /**
     * حجز وتوليد رقم الفاتورة التالي بشكل ذري آمن (Atomic) باستخدام DB::transaction و lockForUpdate()
     * يضمن عدم تكرار رقم الفاتورة حتى عند تزامن عدة طلبات في نفس اللحظة.
     *
     * @return array{sequence: int, invoice_number: string} التسلسل الرقمي ورقم الفاتورة الكامل
     */
    public function allocateNextInvoiceNumber(): array
    {
        return DB::transaction(function (): array {
            // قفل سجل الجهاز أثناء التحديث لمنع التضارب المتزامن (Race Condition)
            $lockedDevice = static::query()
                ->whereKey($this->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedDevice->loadMissing('branch');

            // زيادة العداد بمقدار 1 وحفظه فوراً
            $nextSequence = $lockedDevice->last_invoice_sequence + 1;
            $lockedDevice->update(['last_invoice_sequence' => $nextSequence]);

            // مزامنة القيمة في الكائن الحالي بالذاكرة
            $this->last_invoice_sequence = $nextSequence;

            // بناء رقم الفاتورة المركب: رمز الفرع - رمز الجهاز - التسلسل (6 خانات)
            $branchCode = strtoupper($lockedDevice->branch?->code ?? 'BR00');
            $deviceCode = strtoupper($lockedDevice->device_code);
            $invoiceNumber = sprintf('%s-%s-%06d', $branchCode, $deviceCode, $nextSequence);

            return [
                'sequence' => $nextSequence,
                'invoice_number' => $invoiceNumber,
            ];
        });
    }
}
