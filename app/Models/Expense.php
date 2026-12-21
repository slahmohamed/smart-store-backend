<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasLocalizedAttributes;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج المصروفات التشغيلية (Expense)
 * يدير المصروفات اليومية والشهرية للمتجر والفرع (إيجار، كهرباء، رواتب، نقل...)
 * باللغتين العربية والإنجليزية ويربطها بالوردية لتأثيرها المباشر على الصندوق وصافي الربح.
 */
class Expense extends Model
{
    use BelongsToStore;
    use HasFactory;
    use HasLocalizedAttributes;
    use HasOfflineSync;
    use SoftDeletes;

    /**
     * أنواع المصروفات التشغيلية: ثابتة شهرية (تُقسّم على 30 يوماً) أو يومية مباشرة
     */
    public const TYPE_FIXED_MONTHLY = 'fixed_monthly';
    public const TYPE_DAILY = 'daily';

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'local_uuid',
        'store_id',
        'branch_id',
        'shift_id',
        'user_id',
        'expense_type',
        'category_ar',
        'category_en',
        'title_ar',
        'title_en',
        'amount',
        'payment_method',
        'reference_number',
        'expense_date',
        'notes',
        'receipt_path',
        'client_created_at',
        'synced_at',
        'clock_drift_seconds',
    ];

    /**
     * تحويل أنواع البيانات
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expense_date' => 'date',
            'client_created_at' => 'datetime',
            'synced_at' => 'datetime',
            'clock_drift_seconds' => 'integer',
        ];
    }

    /**
     * خاصية محسوبة لإرجاع عنوان المصروف حسب لغة التطبيق الحالية
     *
     * @return string|null
     */
    public function getLocalizedTitleAttribute(): ?string
    {
        return $this->getLocalizedValue('title');
    }

    /**
     * خاصية محسوبة لإرجاع تصنيف المصروف حسب لغة التطبيق الحالية
     *
     * @return string|null
     */
    public function getLocalizedCategoryAttribute(): ?string
    {
        return $this->getLocalizedValue('category');
    }

    /**
     * الفرع الذي يخصه هذا المصروف
     *
     * @return BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * الوردية التي تم الصرف من صندوقها (إن وُجدت)
     *
     * @return BelongsTo
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    /**
     * المستخدم الذي سجّل المصروف
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
