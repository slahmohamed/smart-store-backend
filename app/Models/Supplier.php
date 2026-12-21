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
 * نموذج المورد (Supplier)
 * يمثل شركات وموردي البضائع للمتجر (مثل شركة النور للتجارة في شاشة 10)،
 * ويرتبط بفواتير المشتريات وسندات سداد مستحقات الموردين.
 */
class Supplier extends Model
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
        'store_id',
        'branch_id',
        'name_ar',
        'name_en',
        'contact_person',
        'phone',
        'email',
        'address_ar',
        'address_en',
        'tax_number',
        'current_balance',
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
            'current_balance' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * الفرع المرتبط به المورد (اختياري)
     *
     * @return BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * فواتير المشتريات الواردة من هذا المورد
     *
     * @return HasMany
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'supplier_id');
    }

    /**
     * سندات سداد الديون المدفوعة لهذا المورد عبر علاقة متعددة الأشكال
     *
     * @return MorphMany
     */
    public function debtPayments(): MorphMany
    {
        return $this->morphMany(DebtPayment::class, 'payable');
    }
}
