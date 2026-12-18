<?php

namespace App\Observers;

use App\Services\MereswariSyncService;
use App\VariationLocationDetails;

class MereswariStockObserver
{
    public function saved(VariationLocationDetails $vld): void
    {
        if ($vld->wasChanged('qty_available') || $vld->wasRecentlyCreated) {
            app(MereswariSyncService::class)->pushStock($vld);
        }
    }
}
