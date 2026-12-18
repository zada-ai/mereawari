<?php

namespace App\Observers;

use App\Category;
use App\Services\MereswariSyncService;

class MereswariCategoryObserver
{
    public function saved(Category $category): void
    {
        app(MereswariSyncService::class)->pushCategory($category);
    }

    public function deleted(Category $category): void
    {
        app(MereswariSyncService::class)->deactivateCategory($category);
    }
}
