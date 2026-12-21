<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasLocalizedAttributes;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج إعدادات المتجر (StoreSetting)
 * يدير جميع إعدادات التخصيص للمتجر الواحد (المنطقة الزمنية timezone، البلد country، اللغة،
 * العملة، تنسيق الأرقام والتاريخ، الضرائب، تنبيهات المخزون والصلاحية، الوضع الداكن، والنسخ الاحتياطي).
 */
class StoreSetting extends Model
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
        // البلد والمنطقة الزمنية (الافتراضي Africa/Khartoum)
        'country',
        'timezone',
        'locale',
        'currency_code',
        'currency_symbol_ar',
        'currency_symbol_en',
        // العملة الصعبة المرجعية وسعر الصرف اليومي ونسبة التضخم وسقف خصم الكاشير
        'secondary_currency',
        'exchange_rate',
        'inflation_rate',
        'number_format',
        'date_format',
        'tax_enabled',
        'default_tax_rate',
        'max_discount_percent',
        'expiry_alert_days',
        'low_stock_alert_enabled',
        'allow_negative_stock',
        'dark_mode',
        'auto_backup_enabled',
        'last_backup_at',
        'receipt_header_ar',
        'receipt_header_en',
        'receipt_footer_ar',
        'receipt_footer_en',
    ];

    /**
     * تحويل أنواع البيانات بدقة
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tax_enabled' => 'boolean',
            'default_tax_rate' => 'decimal:2',
            'max_discount_percent' => 'decimal:2',
            'exchange_rate' => 'decimal:4',
            'inflation_rate' => 'decimal:2',
            'expiry_alert_days' => 'integer',
            'low_stock_alert_enabled' => 'boolean',
            'allow_negative_stock' => 'boolean',
            'dark_mode' => 'boolean',
            'auto_backup_enabled' => 'boolean',
            'last_backup_at' => 'datetime',
        ];
    }

    /**
     * خاصية محسوبة لإرجاع تذييل الإيصال حسب اللغة النشطة حالياً
     *
     * @return string|null
     */
    public function getLocalizedReceiptFooterAttribute(): ?string
    {
        return $this->getLocalizedValue('receipt_footer');
    }

    /**
     * خاصية محسوبة لإرجاع ترويسة الإيصال حسب اللغة النشطة حالياً
     *
     * @return string|null
     */
    public function getLocalizedReceiptHeaderAttribute(): ?string
    {
        return $this->getLocalizedValue('receipt_header');
    }
}
