<?php

namespace Modules\FoodDelivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Food-Model-FoodStorePayoutMethodField
 *
 * Single input field definition on a store payout method.
 */
class FoodStorePayoutMethodField extends Model
{
    protected $table = 'food_store_payout_method_fields';

    protected $fillable = [
        'food_store_payout_method_id',
        'input_field_name',
        'placeholder',
        'is_required',
        'input_field_type',
    ];

    protected $casts = [
        'is_required' => 'boolean',
    ];

    /** Payout method this field belongs to. */
    public function method(): BelongsTo
    {
        return $this->belongsTo(FoodStorePayoutMethod::class, 'food_store_payout_method_id');
    }

    /** Store-submitted values for this field. */
    public function infos(): HasMany
    {
        return $this->hasMany(FoodStorePayoutInfo::class, 'food_store_payout_method_field_id');
    }
}
