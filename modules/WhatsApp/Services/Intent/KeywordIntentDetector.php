<?php

namespace Modules\WhatsApp\Services\Intent;

class KeywordIntentDetector implements IntentDetectorInterface
{
    public function detect(string $text): ?string
    {
        $normalized = mb_strtolower(trim($text));

        if ($normalized === '') {
            return null;
        }

        foreach ((array) config('whatsapp.intents', []) as $intent => $keywords) {
            foreach ((array) $keywords as $keyword) {
                $keyword = mb_strtolower(trim((string) $keyword));
                if ($keyword !== '' && (str_contains($normalized, $keyword) || $normalized === $keyword)) {
                    return (string) $intent;
                }
            }
        }

        return null;
    }
}
