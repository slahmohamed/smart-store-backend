<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج دفعة فاتورة البيع / الدفع المختلط (SalePayment)
 * يسمح بتسجيل أكثر من وسيلة دفع لفاتورة واحدة (نقداً + تحويل بنكك + آجل + بطاقة)
 * مع حفظ رقم الإشعار المرجعي للتحويلات البنكية والربط المباشر بالوردية.
 */
class SalePayment extends Model
{
    use BelongsToStore;
    use HasFactory;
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
        'sale_id',
        'shift_id',
        'payment_method_id',
        'method_type',
        'amount',
        'reference_number',
        'normalized_reference_number',
        'notes',
        'client_created_at',
        'synced_at',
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
            'client_created_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * تطبيع رقم عملية التحويل البنكي (بنكك):
     * يحوّل الأرقام العربية/الفارسية (٠١٢٣) إلى إنجليزية (0123) ويزيل المسافات والرموز
     * لمنع التحايل بإضافة فراغ أو شرطة لتكرار نفس الإشعار.
     *
     * @param string|null $raw الرقم المدخل كما هو
     * @return string|null الرقم المطبّع أو null إذا كان فارغاً
     */
    public static function normalizeReference(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $converted = strtr($raw, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        $cleaned = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', trim($converted)));

        return $cleaned !== '' ? substr($cleaned, 0, 100) : null;
    }

    /**
     * الفرع الذي استُلمت فيه الدفعة
     *
     * @return BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * فاتورة المبيعات المرتبطة بهذه الدفعة
     *
     * @return BelongsTo
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    /**
     * الوردية التي سُجلت خلالها هذه الدفعة
     *
     * @return BelongsTo
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    /**
     * طريقة الدفع المعرّفة في إعدادات المتجر
     *
     * @return BelongsTo
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }
}
