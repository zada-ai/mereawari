<?php

namespace App\Support\BulkImport;

use InvalidArgumentException;

/**
 * Which adapter reads a module's files. Each module registers itself when it boots, so the shared importer (the queue
 * job, the pages, the API) never names a module.
 */
class BulkImportRegistry
{
    /** @var array<string, callable(int): ImportAdapter> */
    private static array $makers = [];

    /** @param callable(int): ImportAdapter $maker builds the adapter for a store id */
    public static function register(string $module, callable $maker): void
    {
        self::$makers[$module] = $maker;
    }

    public static function has(string $module): bool
    {
        return isset(self::$makers[$module]);
    }

    public static function make(string $module, int $storeId): ImportAdapter
    {
        if (! self::has($module)) {
            throw new InvalidArgumentException("No bulk importer is registered for \"$module\".");
        }

        return (self::$makers[$module])($storeId);
    }
}
