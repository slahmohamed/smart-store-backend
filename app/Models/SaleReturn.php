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
 * نموذج مرتجع المبيعات (SaleReturn)
 * يوثّق عمليات إرجاع البضائع الجزئية أو الكلية لفاتورة بيع مع طريقة رد المبلغ وإعادة المخزون.
 */
class SaleReturn extends Model
{
    use BelongsToStore;
    use HasFactory;
    use HasOfflineSync;
    use SoftDeletes;

    /**
     * ثوابت حالة المرتجع وطرق الاسترداد
     */
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const REFUND_CASH = 'cash';
    public const REFUND_BANK_TRANSFER = 'bank_transfer';
    public const REFUND_CREDIT_ADJUSTMENT = 'credit_adjustment';
    public const REFUND_CARD = 'card';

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
        'shift_id',
        'sale_id',
        'user_id',
        'customer_id',
        'return_number',
        'reason',
        'total_amount',
        'refunded_amount',
        'refund_method',
        'restock_inventory',
        'status',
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
            'total_amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'restock_inventory' => 'boolean',
            'client_created_at' => 'datetime',
            'synced_at' => 'datetime',
            'clock_drift_seconds' => 'integer',
        ];
    }

    /**
     * الفرع الذي تم فيه المرتجع
     *
     * @return BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * الجهاز الذي سُجّل منه المرتجع
     *
     * @return BelongsTo
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id');
    }

    /**
     * الوردية التي تم خلالها المرتجع
     *
     * @return BelongsTo
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    /**
     * فاتورة البيع الأصلية المرتبطة بهذا المرتجع
     *
     * @return BelongsTo
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    /**
     * المستخدم الذي نفّذ الإرجاع
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * العميل صاحب الفاتورة
     *
     * @return BelongsTo
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /**
     * بنود الأصناف المرتجعة
     *
     * @return HasMany
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class, 'sale_return_id');
    }

    /**
     * حركات المخزون الناتجة عن إعادة الأصناف المرتجعة للمخزون
     *
     * @return MorphMany
     */
    public function stockMovements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'reference');
    }
}
