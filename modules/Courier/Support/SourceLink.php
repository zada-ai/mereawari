<?php

namespace Modules\Courier\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Courier\Events\CourierSourceChanged;
use Modules\Courier\Models\CourierOrder;

/**
 * Tells the owning module (if any) that a courier job changed. Called from every place that moves a job:
 * several of them use bulk `update()` calls, which do not fire model events, so this is explicit rather than an
 * observer. A listener failing must never undo a driver's action.
 */
class SourceLink
{
    public static function changed(string $courierOrderId): void
    {
        DB::afterCommit(function () use ($courierOrderId) {
            try {
                $link = CourierOrder::query()->whereKey($courierOrderId)->first(['id', 'source_type', 'source_id', 'leg']);
                if ($link && $link->source_type && $link->source_id) {
                    event(new CourierSourceChanged($link->source_type, (string) $link->source_id, (string) ($link->leg ?: 'forward'), (string) $link->id));
                }
            } catch (\Throwable $e) {
                Log::warning('Courier source notification failed', ['order_id' => $courierOrderId, 'message' => $e->getMessage()]);
            }
        });
    }
}
