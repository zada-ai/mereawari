<?php

namespace Modules\Ecommerce\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\FoodDelivery\Models\FoodStorePayoutMethod;
use Modules\FoodDelivery\Models\FoodStorePayoutMethodField;

/**
 * @group Ecommerce-Model-EcommerceStorePayoutInfo
 *
 * Store-submitted payout account value for a method field. The method/field
 * definitions themselves are shared with Food (no Food-specific coupling there).
 */
class EcommerceStorePayoutInfo extends Model
{
    use UuidModel;

    protected $table = 'ecommerce_store_payout_infos';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'ecommerce_store_id',
        'food_store_payout_method_id',
        'food_store_payout_method_field_id',
        'value',
    ];

    /** Store that owns this payout info value. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(EcommerceStore::class, 'ecommerce_store_id');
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
