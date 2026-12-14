<?php

namespace Modules\Pharmacy\Models;

use App\Base\Uuid\UuidModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Pharmacy-Model-PharmacyCancellationFeeBreakdown
 *
 * Line-item fee/credit amount attributed to a party on a cancellation.
 */
class PharmacyCancellationFeeBreakdown extends Model
{
    use UuidModel;

    protected $table = 'pharmacy_cancellation_fee_breakdowns';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'pharmacy_order_cancellation_id',
        'label',
        'code',
        'amount',
        'party',
        'sort_order',
    ];

    protected $casts = [
        'amount' => 'float',
        'sort_order' => 'integer',
    ];

    public function cancellation(): BelongsTo
    {
        return $this->belongsTo(PharmacyOrderCancellation::class, 'pharmacy_order_cancellation_id');
    }
}
