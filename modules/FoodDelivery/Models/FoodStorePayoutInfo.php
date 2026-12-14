<?php

namespace Modules\FoodDelivery\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Food-Model-FoodStorePayoutInfo
 *
 * Store-submitted payout account value for a method field.
 */
class FoodStorePayoutInfo extends Model
{
    use UuidModel;

    protected $table = 'food_store_payout_infos';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'food_store_id',
        'food_store_payout_method_id',
        'food_store_payout_method_field_id',
        'value',
    ];

    /** Store that owns this payout info value. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(FoodStore::class, 'food_store_id');
    }

    /** Payout method this value was submitted under. */
    public function method(): BelongsTo
    {
        return $this->belongsTo(FoodStorePayoutMethod::class, 'food_store_payout_method_id');
    }

    /** Field definition this value fills. */
    public function field(): BelongsTo
    {
        return $this->belongsTo(FoodStorePayoutMethodField::class, 'food_store_payout_method_field_id');
    }
}
