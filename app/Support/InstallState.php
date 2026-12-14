<?php

namespace App\Support;

/**
 * Whether the web installer has been completed.
 *
 * Decided ONLY from local state (never from anything fetched over the network):
 *  - APP_INSTALLED=true in .env, or
 *  - the marker file storage/installed written by the installer / `php artisan install:mark-installed`.
 */
class InstallState
{
    public static function markerPath(): string
    {
        return storage_path('installed');
    }

    public static function isInstalled(): bool
    {
        if (filter_var(env('APP_INSTALLED', false), FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        return is_file(self::markerPath());
    }

    public static function markInstalled(): void
    {
        file_put_contents(self::markerPath(), 'installed ' . now()->toIso8601String() . PHP_EOL, LOCK_EX);
    }
}
