<?php

namespace Modules\Grocery\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\FoodDelivery\Models\FoodStorePayoutMethod;
use Modules\FoodDelivery\Models\FoodStorePayoutMethodField;

/**
 * @group Grocery-Model-GroceryStorePayoutInfo
 *
 * Store-submitted payout account value for a method field. The method/field
 * definitions themselves are shared with Food (no Food-specific coupling there).
 */
class GroceryStorePayoutInfo extends Model
{
    use UuidModel;

    protected $table = 'grocery_store_payout_infos';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'grocery_store_id',
        'food_store_payout_method_id',
        'food_store_payout_method_field_id',
        'value',
    ];

    /** Store that owns this payout info value. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(GroceryStore::class, 'grocery_store_id');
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
