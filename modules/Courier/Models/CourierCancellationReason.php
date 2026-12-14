<?php

namespace Modules\Courier\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Courier-Model-CourierCancellationReason
 *
 * A selectable reason for cancelling, with a label per language.
 */
class CourierCancellationReason extends Model
{
    protected $table = 'courier_cancellation_reasons';

    protected $fillable = ['code', 'actor', 'applies_to', 'is_system', 'requires_note', 'active', 'sort_order'];

    protected $casts = ['requires_note' => 'boolean', 'is_system' => 'boolean', 'active' => 'boolean', 'sort_order' => 'integer'];

    /** Whether a driver is offered this reason at a stop of the given type (pickup | dropoff). */
    public function appliesToStop(string $stopType): bool
    {
        return $this->applies_to === 'both' || $this->applies_to === $stopType;
    }

    public function translations(): HasMany
    {
        return $this->hasMany(CourierCancellationReasonTranslation::class, 'reason_id');
    }

    /** The label in the requested language, else the default one, else English, else the code. */
    public function label(?string $locale = null, string $default = 'en'): string
    {
        $locale ??= CourierParcelCategory::requestLocale();
        $this->loadMissing('translations');
        $byLocale = $this->translations->keyBy(fn ($t) => strtolower($t->locale));

        $row = $byLocale->get(strtolower((string) $locale))
            ?? $byLocale->get(substr(strtolower((string) $locale), 0, 2))
            ?? $byLocale->get(strtolower($default))
            ?? $byLocale->get('en')
            ?? $byLocale->first();

        return $row?->label ?: $this->code;
    }
}
