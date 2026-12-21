<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * نموذج ملف الموظف الشخصي والوظيفي (EmployeeProfile)
 * يرتبط بعلاقة واحد-لواحد مع نموذج المستخدم (User) ويحفظ البيانات الرباعية، التواصل،
 * مستندات الهوية/الجواز وتاريخ انتهائها، الصور، والراتب الشهري الأساسي.
 */
class EmployeeProfile extends Model
{
    use BelongsToStore;
    use HasFactory;

    public const GENDER_MALE = 'male';
    public const GENDER_FEMALE = 'female';

    public const ID_TYPE_NATIONAL_ID = 'national_id';
    public const ID_TYPE_PASSPORT = 'passport';

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'user_id',
        'full_name',
        'gender',
        'phone',
        'email',
        'address',
        'age',
        'personal_photo_path',
        'id_type',
        'id_number',
        'id_expiry_date',
        'id_photo_path',
        'base_salary',
    ];

    /**
     * تحويل أنواع الحقول التلقائي
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'age' => 'integer',
            'id_expiry_date' => 'date',
            'base_salary' => 'decimal:2',
        ];
    }

    /**
     * حساب المستخدم المرتبط بهذا الملف الوظيفي
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * التحقق مما إذا كانت هوية الموظف أو جواز سفره منتهية الصلاحية
     *
     * @return bool
     */
    public function isIdExpired(): bool
    {
        if ($this->id_expiry_date === null) {
            return false;
        }

        return Carbon::parse($this->id_expiry_date)->endOfDay()->isPast();
    }

    /**
     * حساب عدد الأيام المتبقية حتى انتهاء صلاحية الهوية (سالب إذا كانت منتهية)
     *
     * @return int|null
     */
    public function daysUntilIdExpiry(): ?int
    {
        if ($this->id_expiry_date === null) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays(Carbon::parse($this->id_expiry_date)->startOfDay(), false);
    }
}
