<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج الوردية (Shift)
 * يدير فتح وإغلاق وردية الكاشير، ويربط كل العمليات المالية (مبيعات، دفعات، مرتجعات،
 * مصروفات، تحصيلات ديون) بالوردية لضبط جرد الصندوق النقدي بدقة عالية.
 */
class Shift extends Model
{
    use BelongsToStore;
    use HasFactory;
    use HasOfflineSync;
    use SoftDeletes;

    /**
     * ثوابت حالات الوردية
     */
    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'store_id',
        'branch_id',
        'device_id',
        'user_id',
        'shift_number',
        'status',
        'opening_cash',
        'expected_cash',
        'actual_cash',
        'cash_difference',
        'total_sales_cash',
        'total_sales_bank',
        'total_sales_card',
        'total_sales_credit',
        'total_returns',
        'total_expenses',
        'total_debt_collections',
        'opened_at',
        'closed_at',
        'notes',
        'client_created_at',
        'synced_at',
        'clock_drift_seconds',
    ];

    /**
     * تحويل أنواع البيانات بدقة مالية DECIMAL(15, 2)
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opening_cash' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'actual_cash' => 'decimal:2',
            'cash_difference' => 'decimal:2',
            'total_sales_cash' => 'decimal:2',
            'total_sales_bank' => 'decimal:2',
            'total_sales_card' => 'decimal:2',
            'total_sales_credit' => 'decimal:2',
            'total_returns' => 'decimal:2',
            'total_expenses' => 'decimal:2',
            'total_debt_collections' => 'decimal:2',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'client_created_at' => 'datetime',
            'synced_at' => 'datetime',
            'clock_drift_seconds' => 'integer',
        ];
    }

    /**
     * الفرع الذي فُتحت فيه الوردية
     *
     * @return BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * الجهاز الذي فُتحت عليه الوردية
     *
     * @return BelongsTo
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id');
    }

    /**
     * الكاشير المسؤول عن الوردية
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * فواتير المبيعات المنفذة خلال هذه الوردية
     *
     * @return HasMany
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'shift_id');
    }

    /**
     * دفعات المبيعات المسجّلة ضمن هذه الوردية
     *
     * @return HasMany
     */
    public function salePayments(): HasMany
    {
        return $this->hasMany(SalePayment::class, 'shift_id');
    }

    /**
     * مرتجعات المبيعات المنفذة خلال هذه الوردية
     *
     * @return HasMany
     */
    public function saleReturns(): HasMany
    {
        return $this->hasMany(SaleReturn::class, 'shift_id');
    }

    /**
     * المصروفات المصروفة من صندوق هذه الوردية
     *
     * @return HasMany
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'shift_id');
    }

    /**
     * عمليات تحصيل أو سداد الديون المرتبطة بهذه الوردية
     *
     * @return HasMany
     */
    public function debtPayments(): HasMany
    {
        return $this->hasMany(DebtPayment::class, 'shift_id');
    }

    /**
     * نطاق استعلام لجلب الورديات المفتوحة حالياً فقط
     *
     * @param Builder $query كائن الاستعلام
     * @return Builder
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    /**
     * حساب النقدية المتوقعة داخل الدرج بناءً على المعادلة المحاسبية للوردية
     *
     * @return float المبلغ النقدي المتوقع في الصندوق
     */
    public function computeExpectedCash(): float
    {
        // الرصيد الافتتاحي + المبيعات النقدية + تحصيلات الديون النقدية - المرتجعات النقدية - المصروفات النقدية
        return round(
            (float) $this->opening_cash
            + (float) $this->total_sales_cash
            + (float) $this->total_debt_collections
            - (float) $this->total_returns
            - (float) $this->total_expenses,
            2
        );
    }
}
