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
 * نموذج فاتورة المشتريات (Purchase)
 * يدير فواتير الشراء من الموردين (شاشة 9 و 10)، مع تتبع حالة الاستلام وحالة السداد
 * (مدفوعة / جزئية / آجل) وربطها بحركات المخزون وسندات سداد الديون.
 */
class Purchase extends Model
{
    use BelongsToStore;
    use HasFactory;
    use HasOfflineSync;
    use SoftDeletes;

    /**
     * ثوابت حالات الاستلام وحالات السداد
     */
    public const STATUS_RECEIVED = 'received';
    public const STATUS_ORDERED = 'ordered';
    public const STATUS_CANCELLED = 'cancelled';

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
        'store_id',
        'branch_id',
        'supplier_id',
        'user_id',
        'invoice_number',
        'supplier_invoice_number',
        'purchase_date',
        'status',
        'payment_status',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'paid_amount',
        'remaining_amount',
        'payment_method',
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
            'purchase_date' => 'date',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'remaining_amount' => 'decimal:2',
            'client_created_at' => 'datetime',
            'synced_at' => 'datetime',
            'clock_drift_seconds' => 'integer',
        ];
    }

    /**
     * الفرع الذي استلم فاتورة الشراء
     *
     * @return BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * المورد صاحب الفاتورة
     *
     * @return BelongsTo
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    /**
     * المستخدم الذي سجّل فاتورة الشراء
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * بنود الأصناف المشتراة داخل الفاتورة
     *
     * @return HasMany
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class, 'purchase_id');
    }

    /**
     * حركات المخزون المرتبطة باستلام هذه الفاتورة
     *
     * @return MorphMany
     */
    public function stockMovements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'reference');
    }
}
