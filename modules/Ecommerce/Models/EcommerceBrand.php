<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @group Ecommerce-Model-EcommerceBrand
 */
class EcommerceBrand extends Model
{
    use SoftDeletes;

    protected $table = 'ecommerce_brands';

    protected $fillable = ['name', 'logo', 'active'];

    protected $casts = ['active' => 'boolean'];

    protected $appends = ['logo_url'];

    public function products(): HasMany
    {
        return $this->hasMany(EcommerceProduct::class, 'ecommerce_brand_id');
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo ? asset('storage/uploads/ecommerce/brands/'.$this->logo) : null;
    }
}
