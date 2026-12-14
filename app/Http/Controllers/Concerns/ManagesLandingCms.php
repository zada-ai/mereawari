<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Languages;
use App\Models\ThirdPartySetting;

/**
 * Shared bits of the landing CMS screens (modules, legal pages): the language tabs and the
 * "AI translate" availability flag.
 */
trait ManagesLandingCms
{
    /**
     * Active admin languages, used for the tab strip. Codes are lower-cased to match the
     * `locale` column of the translation tables.
     *
     * @return array<int, array{code: string, name: string, direction: ?string, is_default: bool}>
     */
    protected function cmsLanguages(): array
    {
        return Languages::where('active', true)
            ->orderByDesc('default_status')
            ->orderBy('name')
            ->get()
            ->map(fn ($language) => [
                'code' => strtolower($language->code),
                'name' => $language->name,
                'direction' => $language->direction,
                'is_default' => (bool) $language->default_status,
            ])
            ->all();
    }

    protected function cmsDefaultLocale(): string
    {
        return strtolower(Languages::where('default_status', true)->value('code') ?? 'en');
    }

    /** The AI translate button needs both the admin switch and an API key. */
    protected function cmsAiEnabled(): bool
    {
        $enabled = ThirdPartySetting::where('module', 'ai-setup')->where('name', 'enable_open_ai_setup')->value('value');

        return (int) $enabled === 1 && ! empty(env('OPEN_AI_API_KEY'));
    }

    /** @return array<int, string> */
    protected function cmsLocaleCodes(): array
    {
        return array_column($this->cmsLanguages(), 'code');
    }
}
