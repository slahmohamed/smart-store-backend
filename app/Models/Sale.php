<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج فاتورة المبيعات (Sale)
 * يمثل القلب التشغيلي لنقطة البيع (شاشة 6، 7، 8)، ويدعم الدفع المختلط (sale_payments)،
 * والمرتجعات (sale_returns)، والعمل أوفلاين (UUID + client_created_at + synced_at + clock_drift_seconds)،
 * مع تثبيت إجمالي التكلفة التاريخية وتكلفة الاستبدال والربح المحقق.
 */
class Sale extends Model
{
    use BelongsToStore;
    use HasFactory;
    use HasOfflineSync;
    use SoftDeletes;

    /**
     * ثوابت حالات الفاتورة وحالات السداد
     */
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_PENDING = 'pending';
    public const STATUS_VOIDED = 'voided';
    public const STATUS_PARTIALLY_RETURNED = 'partially_returned';
    public const STATUS_RETURNED = 'returned';

    public const PAYMENT_PAID = 'paid';
    public const PAYMENT_PARTIAL = 'partial';
    public const PAYMENT_UNPAID = 'unpaid';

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
        'device_id',
        'shift_id',
        'user_id',
        'customer_id',
        'invoice_number',
        'sequence_number',
        'status',
        'payment_status',
        'subtotal',
        'discount_type',
        'discount_value',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'paid_amount',
        'change_amount',
        'remaining_amount',
        'total_cost',
        'total_replacement_cost',
        'profit_amount',
        'notes',
        'is_offline',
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
            'sequence_number' => 'integer',
            'subtotal' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'change_amount' => 'decimal:2',
            'remaining_amount' => 'decimal:2',
            'total_cost' => 'decimal:2',
            'total_replacement_cost' => 'decimal:2',
            'profit_amount' => 'decimal:2',
            'is_offline' => 'boolean',
            'client_created_at' => 'datetime',
            'synced_at' => 'datetime',
            'clock_drift_seconds' => 'integer',
        ];
    }

    /**
     * الفرع الذي صدرت منه الفاتورة
     *
     * @return BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * الجهاز الذي أصدر الفاتورة
     *
     * @return BelongsTo
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id');
    }

    /**
     * الوردية التي تمت خلالها الفاتورة
     *
     * @return BelongsTo
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    /**
     * الكاشير الذي أنشأ الفاتورة
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * العميل المرتبط بالفاتورة
     *
     * @return BelongsTo
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /**
     * بنود الأصناف المباعة في هذه الفاتورة
     *
     * @return HasMany
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class, 'sale_id');
    }

    /**
     * دفعات الدفع المختلط المسجّلة لهذه الفاتورة (نقداً + تحويل بنكي + آجل + بطاقة)
     *
     * @return HasMany
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class, 'sale_id');
    }

    /**
     * عمليات المرتجعات المسجّلة ضد هذه الفاتورة
     *
     * @return HasMany
     */
    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class, 'sale_id');
    }

    /**
     * حركات المخزون الناتجة عن هذه الفاتورة
     *
     * @return MorphMany
     */
    public function stockMovements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'reference');
    }
}
