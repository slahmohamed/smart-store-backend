<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج سداد الديون (DebtPayment)
 * يدير تحصيلات الديون من العملاء (in_from_customer) وسداد المستحقات للموردين (out_to_supplier)،
 * مع ربط العملية بالوردية وحفظ الرصيد قبل السداد وبعده بدقة DECIMAL(15, 2).
 */
class DebtPayment extends Model
{
    use BelongsToStore;
    use HasFactory;
    use HasOfflineSync;
    use SoftDeletes;

    /**
     * ثوابت اتجاه التدفق المالي
     */
    public const DIRECTION_IN_FROM_CUSTOMER = 'in_from_customer';
    public const DIRECTION_OUT_TO_SUPPLIER = 'out_to_supplier';

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'store_id',
        'branch_id',
        'shift_id',
        'user_id',
        'payable_type',
        'payable_id',
        'reference_sale_id',
        'reference_purchase_id',
        'direction',
        'amount',
        'balance_before',
        'balance_after',
        'payment_method',
        'reference_number',
        'notes',
        'paid_at',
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
            'balance_before' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'paid_at' => 'datetime',
            'client_created_at' => 'datetime',
            'synced_at' => 'datetime',
            'clock_drift_seconds' => 'integer',
        ];
    }

    /**
     * الفرع الذي تم فيه السداد
     *
     * @return BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * الوردية المرتبطة بالتحصيل أو الدفع
     *
     * @return BelongsTo
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    /**
     * المستخدم الذي نفّذ السند
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * الطرف المعني بالسداد (Customer أو Supplier)
     *
     * @return MorphTo
     */
    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * فاتورة المبيعات المرجعية (إن كان السداد مخصصاً لفاتورة محددة)
     *
     * @return BelongsTo
     */
    public function referenceSale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'reference_sale_id');
    }

    /**
     * فاتورة المشتريات المرجعية (إن كان السداد مخصصاً لفاتورة شراء محددة)
     *
     * @return BelongsTo
     */
    public function referencePurchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class, 'reference_purchase_id');
    }
}
