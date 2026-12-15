<?php

namespace Modules\Courier\Models;

use App\Models\Admin\Driver;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Courier-Model-CourierDispute
 *
 * A customer's report that a delivered job went wrong, and the admin's decision on it.
 */
class CourierDispute extends Model
{
    public const OPEN = 'open';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    protected $table = 'courier_disputes';

    protected $fillable = [
        'courier_order_id', 'user_id', 'driver_id', 'reason_code', 'note', 'photos', 'status', 'amount_requested_max',
        'resolution_amount', 'driver_charged', 'admin_note', 'resolved_by', 'resolved_at',
    ];

    protected $casts = [
        'photos' => 'array',
        'amount_requested_max' => 'float',
        'resolution_amount' => 'float',
        'driver_charged' => 'boolean',
        'resolved_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(CourierOrder::class, 'courier_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    /** @return list<string> public URLs of the photos the customer attached */
    public function photoUrls(): array
    {
        return array_values(array_map(fn ($p) => asset('storage/'.$p), $this->photos ?? []));
    }
}
