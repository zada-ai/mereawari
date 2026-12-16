<?php

namespace App\ZoneWise;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ZONEWISE: SQL pieces for zone-aware settings.
 *
 * settings:             a zone row overrides the global row with the same name.
 * third_party_settings: a zone that has ANY row of a module (sms, payment ...) uses
 *                       only its own rows for that module, otherwise the global rows.
 */
class ZoneSql
{
    /** "row belongs to the page" condition, as [sql, bindings]. */
    public static function inPage(string $table, array $spec, string $alias = null): array
    {
        $a = $alias ?: $table;
        $keys = $spec[1] ?: ['__none__'];
        $ph = implode(',', array_fill(0, count($keys), '?'));
        if ($table === 'settings') {
            $names = $spec[2] ?: ['__none__'];
            $ph2 = implode(',', array_fill(0, count($names), '?'));
            return ["(COALESCE(`$a`.`category`,'') IN ($ph) OR `$a`.`name` IN ($ph2))", array_merge($keys, $names)];
        }
        return ["(COALESCE(`$a`.`module`,'') IN ($ph))", $keys];
    }

    /** zone row, or global row when the zone has no own value. */
    public static function fallback(string $table, string $zone): array
    {
        $match = $table === 'settings'
            ? "`zw`.`name` = `$table`.`name`"
            : "`zw`.`module` <=> `$table`.`module`";
        return [
            "(`$table`.`zone_id` = ? OR (`$table`.`zone_id` IS NULL AND NOT EXISTS (SELECT 1 FROM `$table` AS `zw` WHERE `zw`.`zone_id` = ? AND $match)))",
            [$zone, $zone],
        ];
    }

    /** Global scope body for Setting / ThirdPartySetting. */
    public static function apply(Builder $q): void
    {
        $table = $q->getModel()->getTable();
        $ctx = ZoneContext::get();
        $edit = $ctx->editZone();

        if ($edit) {
            $spec = $ctx->editSpec();
            if (!$spec || $spec[0] !== $table) {
                $q->whereNull("$table.zone_id");
                return;
            }
            [$in, $inB] = self::inPage($table, $spec);
            [$zoneSql, $zoneB] = $ctx->editStrict()
                ? ["`$table`.`zone_id` = ?", [$edit]]
                : self::fallback($table, $edit);
            $q->whereRaw(
                "(($in AND $zoneSql) OR (NOT $in AND `$table`.`zone_id` IS NULL))",
                array_merge($inB, $zoneB, $inB)
            );
            return;
        }

        $zone = $ctx->runtimeZone();
        if (!$zone) {
            $q->whereNull("$table.zone_id");
            return;
        }
        [$sql, $b] = self::fallback($table, $zone);
        $q->whereRaw($sql, $b);
    }

    /** Copy the global rows of a page into the zone (first save of that zone). */
    public static function seed(string $page, string $zone): void
    {
        $spec = ZoneContext::EDIT_PAGES[$page] ?? null;
        if (!$spec) {
            return;
        }
        $table = $spec[0];
        [$in, $b] = self::inPage($table, $spec);

        DB::transaction(function () use ($table, $in, $b, $zone) {
            $has = DB::table($table)->where('zone_id', $zone)->whereRaw($in, $b)->lockForUpdate()->exists();
            if ($has) {
                return;
            }
            $rows = DB::table($table)->whereNull('zone_id')->whereRaw($in, $b)->get();
            $now = now();
            foreach ($rows as $row) {
                $data = (array) $row;
                if ($table === 'settings') {
                    unset($data['id']);
                } else {
                    $data['id'] = (string) Str::uuid();
                }
                $data['zone_id'] = $zone;
                $data['created_at'] = $now;
                $data['updated_at'] = $now;
                DB::table($table)->insert($data);
            }
        });
    }

    /** Remove a zone's own rows of a page (zone goes back to default). */
    public static function reset(string $page, string $zone): int
    {
        $spec = ZoneContext::EDIT_PAGES[$page] ?? null;
        if (!$spec) {
            return 0;
        }
        [$in, $b] = self::inPage($spec[0], $spec);
        return DB::table($spec[0])->where('zone_id', $zone)->whereRaw($in, $b)->delete();
    }

    /** Does the zone have its own rows for this page? */
    public static function hasOwn(string $page, string $zone): bool
    {
        $spec = ZoneContext::EDIT_PAGES[$page] ?? null;
        if (!$spec) {
            return false;
        }
        [$in, $b] = self::inPage($spec[0], $spec);
        return DB::table($spec[0])->where('zone_id', $zone)->whereRaw($in, $b)->exists();
    }
}
