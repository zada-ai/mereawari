<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @group Ecommerce-Service-Upload
 *
 * Image uploads from sellers and customers. The stored name is a random id plus an extension taken from the file's
 * CONTENT (never the name the client sent), restricted to real photo formats, so an upload can never land as a script
 * or a vector file that carries one.
 */
class EcommerceUpload
{
    public const ALLOWED = ['jpg', 'jpeg', 'png', 'webp'];

    /** Validation rules for an image field; $maxKb defaults to 5 MB. */
    public static function rules(int $maxKb = 5120): array
    {
        return ['image', 'mimes:'.implode(',', self::ALLOWED), 'max:'.$maxKb];
    }

    /** Store [$file] under storage/app/[$directory] on the local disk; returns the stored file name. */
    public static function store(UploadedFile $file, string $directory): string
    {
        $extension = strtolower((string) $file->guessExtension());
        if (! in_array($extension, self::ALLOWED, true)) {
            throw ValidationException::withMessages(['photo' => 'Upload a JPG, PNG or WebP photo.']);
        }
        $name = Str::uuid()->toString().'.'.($extension === 'jpeg' ? 'jpg' : $extension);
        $file->storeAs($directory, $name, 'local');

        return $name;
    }
}
