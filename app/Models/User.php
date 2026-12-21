<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * نموذج المستخدم (User)
 * يجمع بين المصادقة عبر Laravel Sanctum وإدارة الأدوار والصلاحيات عبر Spatie Laravel Permission،
 * مع العزل التلقائي على مستوى المتجر (BelongsToStore) وربط المستخدم بفرعه وحفظ بيانات الدخول بالبصمة.
 */
class User extends Authenticatable
{
    use BelongsToStore;
    use HasApiTokens;
    use HasFactory;
    use HasOfflineSync;
    use HasRoles;
    use Notifiable;
    use SoftDeletes;

    /**
     * اسم الحارس الافتراضي لصلاحيات Spatie
     */
    protected string $guard_name = 'web';

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'store_id',
        'branch_id',
        'name',
        'email',
        'phone',
        'password',
        'locale',
        'avatar_path',
        'biometric_enabled',
        'is_active',
        'is_super_admin',
        'last_login_at',
    ];

    /**
     * الحقول المخفية عند التحويل إلى JSON لحماية البيانات الحساسة
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * تحويل أنواع البيانات التلقائي
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'biometric_enabled' => 'boolean',
            'is_active' => 'boolean',
            'is_super_admin' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * الفرع الافتراضي الذي يعمل به المستخدم
     *
     * @return BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * الورديات التي فتحها هذا المستخدم
     *
     * @return HasMany
     */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class, 'user_id');
    }

    /**
     * فواتير المبيعات التي أصدرها هذا المستخدم (بصفته كاشير)
     *
     * @return HasMany
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'user_id');
    }

    /**
     * فواتير المشتريات التي سجّلها هذا المستخدم
     *
     * @return HasMany
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'user_id');
    }

    /**
     * مرتجعات المبيعات التي نفذها هذا المستخدم
     *
     * @return HasMany
     */
    public function saleReturns(): HasMany
    {
        return $this->hasMany(SaleReturn::class, 'user_id');
    }

    /**
     * المصروفات التي سجلها هذا المستخدم
     *
     * @return HasMany
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'user_id');
    }

    /**
     * ملف الموظف الشخصي والوظيفي المرتبط بهذا المستخدم (علاقة واحد-لواحد)
     *
     * @return HasOne
     */
    public function employeeProfile(): HasOne
    {
        return $this->hasOne(EmployeeProfile::class, 'user_id');
    }

    /**
     * حركات الراتب (الحوافز والخصومات) المسجلة لهذا الموظف
     *
     * @return HasMany
     */
    public function salaryAdjustments(): HasMany
    {
        return $this->hasMany(SalaryAdjustment::class, 'user_id');
    }

    /**
     * سجلات التدقيق المرتبطة بإجراءات هذا المستخدم
     *
     * @return HasMany
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'user_id');
    }

    /**
     * التحقق مما إذا كان المستخدم يعمل بدور الكاشير فقط (دون أدوار إدارية أو محاسبية أعلى)
     * يُستخدم لإخفاء أسعار التكلفة وهوامش الأرباح وتقييد عرض المبيعات بمبيعاته فقط.
     *
     * @return bool
     */
    public function isCashierOnly(): bool
    {
        return $this->hasRole('cashier') && !$this->hasAnyRole(['owner', 'manager', 'accountant']);
    }

    /**
     * التحقق من أحقية المستخدم في الاطلاع على التكاليف المالية وهوامش الأرباح
     *
     * @return bool
     */
    public function canViewFinancialCosts(): bool
    {
        return !$this->isCashierOnly();
    }
}
