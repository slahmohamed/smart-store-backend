<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasLocalizedAttributes;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج العميل (Customer)
 * يمثل عملاء المتجر سواء العميل النقدي الافتراضي أو عملاء البيع الآجل،
 * مع تتبع الرصيد المستحق (current_balance) وسقف الائتمان وسندات سداد الديون.
 */
class Customer extends Model
{
    use BelongsToStore;
    use HasFactory;
    use HasLocalizedAttributes;
    use HasOfflineSync;
    use SoftDeletes;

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
        'name_ar',
        'name_en',
        'phone',
        'email',
        'address_ar',
        'address_en',
        'credit_limit',
        'current_balance',
        'is_default',
        'is_active',
        'notes',
    ];

    /**
     * تحويل أنواع البيانات
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'current_balance' => 'decimal:2',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * الفرع المرتبط به العميل (اختياري)
     *
     * @return BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * فواتير المبيعات الخاصة بهذا العميل
     *
     * @return HasMany
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'customer_id');
    }

    /**
     * مرتجعات المبيعات المرتبطة بهذا العميل
     *
     * @return HasMany
     */
    public function saleReturns(): HasMany
    {
        return $this->hasMany(SaleReturn::class, 'customer_id');
    }

    /**
     * سندات تحصيل وسداد الديون الخاصة بهذا العميل عبر علاقة متعددة الأشكال
     *
     * @return MorphMany
     */
    public function debtPayments(): MorphMany
    {
        return $this->morphMany(DebtPayment::class, 'payable');
    }

    /**
     * التحقق من إمكانية البيع الآجل للعميل ضمن سقف الائتمان المسموح به
     *
     * @param float $additionalDebt قيمة الدين الإضافي المطلوب تحميله
     * @return bool true إذا كان ضمن السقف المسموح (أو إذا كان سقف الائتمان 0 أي مفتوح للعميل الآجل)
     */
    public function canAcceptCredit(float $additionalDebt): bool
    {
        // العميل النقدي الافتراضي لا يُسمح له بالبيع الآجل إطلاقاً
        if ($this->is_default) {
            return false;
        }

        if ((float) $this->credit_limit <= 0) {
            return true;
        }

        return ((float) $this->current_balance + $additionalDebt) <= (float) $this->credit_limit;
    }
}
