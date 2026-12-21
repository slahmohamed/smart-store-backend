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
 * نموذج الفرع (Branch)
 * يمثل فرعاً مستقلاً داخل المتجر، ويمتلك مخزونه الخاص عبر دفعات الصلاحية (product_batches)
 * وأجهزته ووردياته ومبيعاته ومشترياته ومصروفاته.
 */
class Branch extends Model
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
        'code',
        'name_ar',
        'name_en',
        'phone',
        'address_ar',
        'address_en',
        'is_main',
        'is_active',
    ];

    /**
     * تحويل أنواع الحقول
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_main' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * المستخدمون المرتبطون بهذا الفرع
     *
     * @return HasMany
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'branch_id');
    }

    /**
     * أجهزة نقاط البيع المسجّلة في هذا الفرع
     *
     * @return HasMany
     */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class, 'branch_id');
    }

    /**
     * دفعات المخزون والصلاحية الموجودة داخل هذا الفرع
     *
     * @return HasMany
     */
    public function productBatches(): HasMany
    {
        return $this->hasMany(ProductBatch::class, 'branch_id');
    }

    /**
     * الورديات المفتوحة والمغلقة في هذا الفرع
     *
     * @return HasMany
     */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class, 'branch_id');
    }

    /**
     * فواتير المبيعات الصادرة من هذا الفرع
     *
     * @return HasMany
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'branch_id');
    }

    /**
     * فواتير المشتريات الواردة لهذا الفرع
     *
     * @return HasMany
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'branch_id');
    }

    /**
     * حركات المخزون داخل هذا الفرع
     *
     * @return HasMany
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'branch_id');
    }

    /**
     * مصروفات هذا الفرع
     *
     * @return HasMany
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'branch_id');
    }
}
