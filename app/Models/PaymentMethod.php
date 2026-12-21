<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasLocalizedAttributes;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج طريقة الدفع (PaymentMethod)
 * يمثل وسائل الدفع المتاحة في المتجر (نقداً، تحويل بنكي/بنكك، آجل، بطاقة، محفظة إلكترونية)
 * ويدعم عرض الاسم باللغتين العربية والإنجليزية.
 */
class PaymentMethod extends Model
{
    use BelongsToStore;
    use HasFactory;
    use HasLocalizedAttributes;
    use HasOfflineSync;
    use SoftDeletes;

    /**
     * ثوابت أنواع طرق الدفع المعتمدة في النظام
     */
    public const TYPE_CASH = 'cash';
    public const TYPE_BANK_TRANSFER = 'bank_transfer';
    public const TYPE_CREDIT = 'credit';
    public const TYPE_CARD = 'card';
    public const TYPE_MOBILE_WALLET = 'mobile_wallet';

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'store_id',
        'code',
        'name_ar',
        'name_en',
        'type',
        'is_default',
        'is_active',
        'sort_order',
    ];

    /**
     * تحويل أنواع البيانات
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * دفعات المبيعات المنفذة باستخدام طريقة الدفع هذه
     *
     * @return HasMany
     */
    public function salePayments(): HasMany
    {
        return $this->hasMany(SalePayment::class, 'payment_method_id');
    }
}
