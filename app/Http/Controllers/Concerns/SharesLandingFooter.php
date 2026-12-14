<?php

namespace App\Http\Controllers\Concerns;

use App\Services\Landing\LandingSectionCatalog;

/** The contact block of the landing footer, taken from the Contact section so there is one source. */
trait SharesLandingFooter
{
    /** @return array{address: ?string, phone: ?string, email: ?string} */
    protected function footerContact(?string $locale): array
    {
        $contact = app(LandingSectionCatalog::class)->forLocale($locale)['contact'] ?? [];

        $clean = fn ($value) => filled($value) ? trim(strip_tags((string) $value)) : null;

        return [
            'address' => $clean($contact['extra']['address'] ?? null),
            'phone' => $clean($contact['settings']['phone'] ?? null),
            'email' => $clean($contact['settings']['email'] ?? null),
        ];
    }
}
