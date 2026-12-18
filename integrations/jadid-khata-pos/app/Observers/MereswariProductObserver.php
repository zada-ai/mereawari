<?php

namespace App\Observers;

use App\Product;
use App\Services\MereswariSyncService;

class MereswariProductObserver
{
    public function saved(Product $product): void
    {
        app(MereswariSyncService::class)->pushProduct($product);
    }

    public function deleted(Product $product): void
    {
        app(MereswariSyncService::class)->deactivateProduct($product);
    }
}
