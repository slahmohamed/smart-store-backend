<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * نموذج حركة الراتب (SalaryAdjustment)
 * يُسجّل الحوافز والمكافآت أو الخصومات (فرق درج، سلفية، دين، أخرى) للموظف
 * مع ربطها بشهر المحاسبة (YYYY-MM) وهوية المدير أو المالك الذي سجلها.
 */
class SalaryAdjustment extends Model
{
    use BelongsToStore;
    use HasFactory;

    // أنواع حركات الراتب
    public const TYPE_BONUS = 'bonus';
    public const TYPE_DEDUCTION = 'deduction';

    // تصنيفات حركات الراتب
    public const CATEGORY_CASH_SHORTAGE = 'cash_shortage';
    public const CATEGORY_ADVANCE = 'advance';
    public const CATEGORY_DEBT = 'debt';
    public const CATEGORY_INCENTIVE = 'incentive';
    public const CATEGORY_OTHER = 'other';

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'user_id',
        'created_by',
        'type',
        'category',
        'amount',
        'reason',
        'adjustment_date',
        'month_year',
    ];

    /**
     * تحويل أنواع البيانات التلقائي
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'adjustment_date' => 'date',
        ];
    }

    /**
     * الموظف المعني بحركة الراتب
     *
     * @return BelongsTo
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * المدير أو المالك الذي أضاف هذه الحركة
     *
     * @return BelongsTo
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
