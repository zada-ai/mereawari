<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @group Ecommerce-Model-EcommerceStoreTiming
 *
 * Weekly open/close hours row for a ecommerce store.
 */
class EcommerceStoreTiming extends Model
{
    protected $table = 'ecommerce_store_timings';

    protected $fillable = [
        'ecommerce_store_id',
        'day_of_week',
        'opens_at',
        'closes_at',
        'is_closed',
    ];

    protected $casts = [
        'day_of_week' => 'integer',
        'is_closed' => 'boolean',
    ];

    public const DAYS = [
        0 => 'Sunday',
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
    ];

    /** Store these timings belong to. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(EcommerceStore::class, 'ecommerce_store_id');
    }

    /** Default Mon–Sun hours used when seeding a new store week. */
    public static function defaultWeek(): array
    {
        return collect(range(0, 6))->map(fn (int $day) => [
            'day_of_week' => $day,
            'opens_at' => '09:00',
            'closes_at' => '22:00',
            'is_closed' => false,
        ])->all();
    }

    /**
     * Always-open hours for demo / catalog seed data — mirrors
     * FoodDelivery\Models\StoreTiming::demoWeek(). Realistic 09:00-22:00 hours
     * on seeded demo stores mean they read as "closed" for large chunks of the
     * day depending on server time, which defeats the point of demo data
     * (browsable at any time while testing/demoing).
     */
    public static function demoWeek(): array
    {
        return collect(range(0, 6))->map(fn (int $day) => [
            'day_of_week' => $day,
            'opens_at' => '00:00',
            'closes_at' => '23:59',
            'is_closed' => false,
        ])->all();
    }
}
