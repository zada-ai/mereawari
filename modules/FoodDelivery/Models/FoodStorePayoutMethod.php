<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Food-Model-FoodStorePayoutMethod
 *
 * Admin-configured payout method (e.g. bank/UPI) with dynamic fields.
 */
class FoodStorePayoutMethod extends Model
{
    protected $table = 'food_store_payout_methods';

    protected $fillable = [
        'method_name',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    /** Input fields defined for this payout method. */
    public function fields(): HasMany
    {
        return $this->hasMany(FoodStorePayoutMethodField::class, 'food_store_payout_method_id');
    }

    /** Store-submitted values for this payout method. */
    public function infos(): HasMany
    {
        return $this->hasMany(FoodStorePayoutInfo::class, 'food_store_payout_method_id');
    }
}
