<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasLocalizedAttributes;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج فئة المنتجات (Category)
 * يدعم التصنيف الهرمي (فئة رئيسية وفئات فرعية) والترجمة الثنائية (عربي / إنجليزي).
 */
class Category extends Model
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
        'parent_id',
        'name_ar',
        'name_en',
        'description_ar',
        'description_en',
        'icon',
        'color',
        'sort_order',
        'is_active',
    ];

    /**
     * تحويل أنواع البيانات
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * الفئة الأب (في حال كانت هذه الفئة فرعية)
     *
     * @return BelongsTo
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /**
     * الفئات الفرعية التابعة لهذه الفئة
     *
     * @return HasMany
     */
    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    /**
     * المنتجات المصنّفة تحت هذه الفئة
     *
     * @return HasMany
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }
}
