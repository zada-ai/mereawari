<?php

namespace Modules\Courier\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @group Courier-Model-CourierParcelCategory
 *
 * What a parcel is (Gifts, Documents, ...): translated name, flat per-parcel surcharge, and a
 * `blocked` flag for things we do not carry.
 */
class CourierParcelCategory extends Model
{
    protected $table = 'courier_parcel_categories';

    protected $fillable = ['code', 'image', 'surcharge', 'default_fragile', 'blocked', 'sort_order', 'active'];

    protected $casts = ['default_fragile' => 'boolean', 'blocked' => 'boolean', 'active' => 'boolean'];

    public function translations(): HasMany
    {
        return $this->hasMany(CourierParcelCategoryTranslation::class, 'category_id');
    }

    public function imageUrl(): ?string
    {
        return $this->image ? asset('storage/'.$this->image) : null;
    }

    /** Language the mobile app asked for: `?lang=es` or the Accept-Language header ("es-ES,es;q=0.9" -> "es-es"). */
    public static function requestLocale(): ?string
    {
        $raw = request()->query('lang') ?: request()->header('Accept-Language');
        $first = strtolower(trim(explode(',', explode(';', (string) $raw)[0])[0]));

        return $first !== '' ? $first : null;
    }

    /** Requested locale (then its base language), then the default one, then English, then the code. */
    public function translated(?string $locale = null, string $default = 'en'): array
    {
        $locale ??= self::requestLocale();
        $this->loadMissing('translations');
        $byLocale = $this->translations->keyBy(fn ($t) => strtolower($t->locale));

        $row = $byLocale->get(strtolower((string) $locale))
            ?? $byLocale->get(substr(strtolower((string) $locale), 0, 2))
            ?? $byLocale->get(strtolower($default))
            ?? $byLocale->get('en')
            ?? $byLocale->first();

        return [
            'name' => $row?->name ?: $this->code,
            'description' => $row?->description,
        ];
    }

    /** @return array<string, mixed> */
    public function toCustomer(?string $locale = null, string $default = 'en'): array
    {
        return $this->translated($locale, $default) + [
            'id' => $this->id,
            'code' => $this->code,
            'image_url' => $this->imageUrl(),
            'surcharge' => (float) $this->surcharge,
            'default_fragile' => (bool) $this->default_fragile,
            'blocked' => (bool) $this->blocked,
        ];
    }
}
