<?php

use App\Support\InstallState;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The web installer is only served until the installation is recorded locally (storage/installed).
     * An installation that already has users was installed before this marker existed: record it, so
     * updating never puts a live site back into installer mode. A fresh database has no users yet at
     * this point (migrations run before seeding), so a new install still gets the installer.
     */
    public function up()
    {
        if (Schema::hasTable('users') && DB::table('users')->exists() && ! InstallState::isInstalled()) {
            InstallState::markInstalled();
        }
    }

    public function down()
    {
        // The marker is deliberately left in place.
    }
};
