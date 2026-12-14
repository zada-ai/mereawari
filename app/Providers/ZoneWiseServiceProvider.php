<?php

namespace App\Providers;

use App\ZoneWise\ZoneContext;
use App\ZoneWise\ZoneSql;
use App\ZoneWise\ZoneWiseMiddleware;
use App\ZoneWise\ZoneWiseController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;

/**
 * ZONEWISE: zone-wise settings, promo codes, banners, notifications, rental
 * packages, subscriptions and agents. Remove this provider from config/app.php
 * to switch everything back to the old (global) behaviour.
 */
class ZoneWiseServiceProvider extends ServiceProvider
{
    /** true once the zone_id columns exist and the rules are active */
    public static bool $active = false;

    /** models that get a "Zone" field (NULL = all zones) */
    public const ASSIGN_MODELS = [
        \App\Models\Admin\Promo::class,
        \App\Models\Master\BannerImage::class,
        \App\Models\Admin\Notification::class,
        \App\Models\Master\PackageType::class,
        \App\Models\Admin\PackageType::class,
        \App\Models\Admin\Subscription::class,
        \App\Models\Admin\Agents::class,
        \App\Models\Admin\Airport::class, // ZW5
    ];

    public function register(): void
    {
        $this->app->scoped(ZoneContext::class, fn () => new ZoneContext());
    }

    public function boot(): void
    {
        if (!$this->ready()) {
            return;
        }
        self::$active = true;

        $this->bootSettings();
        $this->bootAssignModels();

        $this->app['router']->pushMiddlewareToGroup('web', ZoneWiseMiddleware::class);
        $this->routes();
    }

    /** columns exist? (cached once true, so the check costs nothing later) */
    protected function ready(): bool
    {
        try {
            $key = self::readyKey();
            if (Cache::get($key)) {
                return true;
            }
            $ok = Schema::hasColumn('settings', 'zone_id') && Schema::hasColumn('third_party_settings', 'zone_id');
            if ($ok) {
                Cache::forever($key, true);
            }
            return $ok;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** per database, so a staging copy sharing the cache never fools the live site */
    public static function readyKey(): string
    {
        $c = config('database.default');
        return 'zonewise_ready_v1_' . md5((string) config("database.connections.$c.database"));
    }

    protected function bootSettings(): void
    {
        $models = [
            \App\Models\Setting::class => 'settings',
            \App\Models\Admin\Setting::class => 'settings',
            \App\Models\ThirdPartySetting::class => 'third_party_settings',
        ];

        foreach ($models as $cls => $table) {
            if (!class_exists($cls)) {
                continue;
            }
            $cls::addGlobalScope('zonewise', function (Builder $q) {
                ZoneSql::apply($q);
            });

            // new rows written while editing a zone belong to that zone
            $cls::creating(function ($m) use ($table) {
                $ctx = ZoneContext::get();
                $zone = $ctx->editZone();
                $spec = $ctx->editSpec();
                if (!$zone || !$spec || $spec[0] !== $table || $m->zone_id) {
                    return;
                }
                $in = $table === 'settings'
                    ? (in_array((string) $m->category, $spec[1], true) || in_array((string) $m->name, $spec[2], true))
                    : in_array((string) $m->module, $spec[1], true);
                if ($in) {
                    $m->zone_id = $zone;
                }
            });
        }
    }

    protected function bootAssignModels(): void
    {
        foreach (self::ASSIGN_MODELS as $cls) {
            if (!class_exists($cls)) {
                continue;
            }

            // admin form sends X-Zone-Assign: <zone id> or "all"
            $cls::saving(function ($m) {
                $r = app()->runningInConsole() ? null : request();
                if (!$r || !$r->headers->has('X-Zone-Assign') || $r->is('api/*')) {
                    return;
                }
                $zone = trim((string) $r->header('X-Zone-Assign'));
                if ($zone === '' || $zone === 'all') {
                    $m->zone_id = null;
                    return;
                }
                $zoneLocation = DB::table('zones')->where('id', $zone)->value('service_location_id');
                if ($zoneLocation === null) {
                    throw ValidationException::withMessages(['zone_id' => 'Unknown zone selected.']);
                }
                $loc = $m->getAttribute('service_location_id');
                if ($loc && $loc !== $zoneLocation) {
                    throw ValidationException::withMessages([
                        'zone_id' => 'This zone is not inside the selected service location.',
                    ]);
                }
                $m->zone_id = $zone;
            });

            // app side: show only "all zones" rows + rows of the current zone
            $cls::addGlobalScope('zonewise', function (Builder $q) use ($cls) {
                $r = app()->runningInConsole() ? null : request();
                if (!$r || !$r->is('api/*')) {
                    return;
                }
                $ctx = ZoneContext::get();
                if (in_array($cls, [\App\Models\Admin\Promo::class, \App\Models\Master\PackageType::class, \App\Models\Admin\PackageType::class], true)) {
                    $zone = $ctx->rideZone();          // pickup zone only
                } elseif (in_array($cls, [\App\Models\Master\BannerImage::class, \App\Models\Admin\Subscription::class], true)) {
                    $zone = $ctx->runtimeZone();       // pickup zone, else user's / driver's zone
                } else {
                    return;                            // notifications, agents: admin side only
                }
                if (!$zone) {
                    return;
                }
                $t = $q->getModel()->getTable();
                $q->where(function ($w) use ($t, $zone) {
                    $w->whereNull("$t.zone_id")->orWhere("$t.zone_id", $zone);
                });
            });
        }
    }

    protected function routes(): void
    {
        Route::middleware(['web', 'auth:sanctum', config('jetstream.auth_session')])
            ->prefix('zone-wise')
            ->group(function () {
                Route::get('/zones', [ZoneWiseController::class, 'zones']);
                foreach (ZoneContext::EDIT_PAGES as $page => $spec) {
                    Route::middleware('permission:' . $spec[3])
                        ->get('/status/' . $page, [ZoneWiseController::class, 'status'])->defaults('page', $page);
                    Route::middleware('permission:' . $spec[3])
                        ->post('/reset/' . $page, [ZoneWiseController::class, 'reset'])->defaults('page', $page);
                }
            });
    }
}
