<?php

namespace App\Support\BulkImport;

/** What this server's PHP lets a browser upload, so the page can warn before a big file is sent and fails. */
class ServerLimits
{
    /** The largest single upload in megabytes: the smaller of PHP's file limit and its whole-request limit. */
    public static function uploadMegabytes(): int
    {
        $limits = array_filter([self::bytes((string) ini_get('upload_max_filesize')), self::bytes((string) ini_get('post_max_size'))], fn ($b) => $b > 0);

        return $limits ? (int) floor(min($limits) / 1048576) : 0; // 0 = no limit set
    }

    public static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return 0;
        }
        $number = (float) $value;

        return (int) match (strtolower(substr($value, -1))) {
            'g' => $number * 1073741824,
            'm' => $number * 1048576,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
