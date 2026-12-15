<?php

namespace Modules\Pharmacy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Pharmacy-Model-PharmacyCategory
 */
class PharmacyCategory extends Model
{
    use SoftDeletes;

    protected $table = 'pharmacy_categories';

    protected $fillable = [
        'pharmacy_store_id',
        'name',
        'image',
        'sort_order',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    protected $appends = ['image_url'];

    public function store(): BelongsTo
    {
        return $this->belongsTo(PharmacyStore::class, 'pharmacy_store_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(PharmacyProduct::class, 'pharmacy_category_id')->orderBy('sort_order');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/uploads/pharmacy/categories/'.$this->image) : null;
    }
}
