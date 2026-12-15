<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

/**
 * Where the Firebase Admin (service account) key lives.
 *
 * The key is a SECRET: it must never be inside the web root (public/). Resolution order:
 *   1. FIREBASE_CREDENTIALS / GOOGLE_APPLICATION_CREDENTIALS in .env - any path you choose, ideally outside the project;
 *   2. storage/app/firebase/firebase.json - written by Settings > Firebase (storage/app is not web accessible);
 *   3. resources/firebase/firebase.example.json - an inert placeholder so the SDK can boot before a key is uploaded.
 *
 * A key left in the old public location (public/push-configurations/firebase.json) is moved to (2) and deleted
 * from public/ automatically.
 */
class FirebaseCredentials
{
    public static function privatePath(): string
    {
        return storage_path('app/firebase/firebase.json');
    }

    public static function legacyPublicPath(): string
    {
        return public_path('push-configurations/firebase.json');
    }

    public static function placeholderPath(): string
    {
        return resource_path('firebase/firebase.example.json');
    }

    public static function envPath(): ?string
    {
        foreach (['FIREBASE_CREDENTIALS', 'GOOGLE_APPLICATION_CREDENTIALS'] as $name) {
            $value = trim((string) env($name, ''));
            if ($value !== '' && is_file($value)) {
                return $value;
            }
        }

        return null;
    }

    /** True when a real key (not the placeholder) is available. */
    public static function isConfigured(): bool
    {
        self::secureLegacyFile();

        return self::envPath() !== null || is_file(self::privatePath());
    }

    /** The file the Firebase SDK should read. Always an existing file. */
    public static function path(): string
    {
        self::secureLegacyFile();

        if ($env = self::envPath()) {
            return $env;
        }

        return is_file(self::privatePath()) ? self::privatePath() : self::placeholderPath();
    }

    /**
     * Move a key found in the public web root to private storage and remove the public copy.
     */
    public static function secureLegacyFile(): bool
    {
        $legacy = self::legacyPublicPath();

        if (! is_file($legacy)) {
            return true;
        }

        try {
            // The placeholder that older packages shipped here is not a key: just remove it.
            $legacyData = json_decode((string) @file_get_contents($legacy), true);
            $isPlaceholder = ! is_array($legacyData)
                || str_starts_with((string) ($legacyData['private_key_id'] ?? ''), 'YOUR_')
                || sha1_file($legacy) === sha1_file(self::placeholderPath());

            if ($isPlaceholder) {
                return unlink($legacy);
            }

            if (! is_file(self::privatePath())) {
                $directory = dirname(self::privatePath());
                if (! is_dir($directory)) {
                    mkdir($directory, 0700, true);
                }

                if (! copy($legacy, self::privatePath())) {
                    throw new \RuntimeException('copy failed');
                }
                chmod(self::privatePath(), 0600);
            }

            // The private copy now exists (this one, or a newer upload): the public one must go.
            if (! unlink($legacy)) {
                throw new \RuntimeException('could not delete the public copy');
            }

            Log::warning('firebase_credentials_moved_out_of_web_root', ['to' => self::privatePath()]);

            return true;
        } catch (\Throwable $e) {
            Log::error('firebase_credentials_still_in_web_root', [
                'error' => $e->getMessage(),
                'action' => 'delete public/push-configurations/firebase.json and upload the key in Settings > Firebase',
            ]);

            return false;
        }
    }

    /**
     * Validate an uploaded service-account file and store it privately (0600, outside public/).
     *
     * @return string|null an error message, or null on success
     */
    public static function store(UploadedFile $file): ?string
    {
        $data = json_decode((string) file_get_contents($file->getRealPath()), true);

        if ($error = self::validate($data)) {
            return $error;
        }

        $directory = dirname(self::privatePath());
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        file_put_contents(self::privatePath(), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        chmod(self::privatePath(), 0600);

        // Never leave a copy in the web root.
        if (is_file(self::legacyPublicPath())) {
            @unlink(self::legacyPublicPath());
        }

        return null;
    }

    public static function validate(mixed $data): ?string
    {
        if (! is_array($data)) {
            return 'The file is not valid JSON.';
        }

        if (($data['type'] ?? null) !== 'service_account') {
            return 'The file must be a Firebase service account key (type "service_account").';
        }

        foreach (['project_id', 'private_key', 'client_email'] as $key) {
            if (empty($data[$key]) || ! is_string($data[$key])) {
                return "The service account key is missing \"{$key}\".";
            }
        }

        if (! str_contains($data['private_key'], 'BEGIN PRIVATE KEY') || ! filter_var($data['client_email'], FILTER_VALIDATE_EMAIL)) {
            return 'The service account key looks malformed.';
        }

        return null;
    }
}
