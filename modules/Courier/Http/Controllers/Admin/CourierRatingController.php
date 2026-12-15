<?php

namespace Modules\Courier\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Courier\Models\CourierOrderRating;

/**
 * @group Courier-Admin-Ratings
 *
 * What customers said about their drivers, and each driver's courier average.
 */
class CourierRatingController extends Controller
{
    public function index(Request $request): Response
    {
        $stars = $request->integer('stars') ?: null;

        $ratings = CourierOrderRating::query()
            ->with(['order:id,order_no', 'driver:id,name,mobile', 'user:id,name'])
            ->where('skipped', false)
            ->when($stars, fn ($q) => $q->where('rating', $stars))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        // Courier-only averages (the driver's overall rating on their user record also counts other modules).
        $drivers = CourierOrderRating::query()
            ->where('skipped', false)
            ->whereNotNull('driver_id')
            ->select('driver_id', DB::raw('avg(rating) as average'), DB::raw('count(*) as total'))
            ->groupBy('driver_id')
            ->orderBy('average')
            ->limit(20)
            ->get();
        $names = \App\Models\Admin\Driver::query()->whereIn('id', $drivers->pluck('driver_id'))->pluck('name', 'id');

        return Inertia::render('courier/admin/ratings/index', [
            'ratings' => [
                'data' => $ratings->getCollection()->map(fn (CourierOrderRating $r) => [
                    'id' => $r->id,
                    'order_id' => $r->courier_order_id,
                    'order_no' => $r->order?->order_no,
                    'customer' => $r->user?->name,
                    'driver' => $r->driver?->name,
                    'stars' => (int) $r->rating,
                    'comment' => $r->comment,
                    'tags' => $r->tags ?? [],
                    'at' => $r->created_at?->toDateTimeString(),
                ])->values(),
                'current_page' => $ratings->currentPage(),
                'last_page' => $ratings->lastPage(),
                'total' => $ratings->total(),
            ],
            'drivers' => $drivers->map(fn ($d) => [
                'driver_id' => $d->driver_id,
                'name' => $names[$d->driver_id] ?? ('#'.$d->driver_id),
                'average' => round((float) $d->average, 2),
                'total' => (int) $d->total,
            ])->values(),
            'stars' => $stars,
        ]);
    }
}
