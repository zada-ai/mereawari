<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Illuminate\Http\Request;
use App\Models\Admin\Driver;
use App\Models\Admin\DriverCommissionGroup;
use App\Base\Libraries\QueryFilter\QueryFilterContract;

class DriverCommissionGroupController extends Controller
{
    public function index()
    {
        return Inertia::render('pages/commission_groups/index', ['app_for' => env('APP_FOR')]);
    }

    public function list(QueryFilterContract $queryFilter, Request $request)
    {
        $query = DriverCommissionGroup::withCount('drivers')->orderBy('created_at', 'DESC');

        $results = $queryFilter->builder($query)->paginate();

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    public function store(Request $request)
    {
        if (env('APP_FOR') == 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $group = DriverCommissionGroup::create($this->validated($request));

        return response()->json([
            'successMessage' => 'Commission group created successfully.',
            'group' => $group,
        ], 201);
    }

    public function update(Request $request, DriverCommissionGroup $group)
    {
        if (env('APP_FOR') == 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $group->update($this->validated($request));

        return response()->json([
            'successMessage' => 'Commission group updated successfully.',
            'group' => $group,
        ], 201);
    }

    public function updateStatus(Request $request, DriverCommissionGroup $group)
    {
        if (env('APP_FOR') == 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $group->update(['active' => (bool) $request->status]);

        return response()->json(['successMessage' => 'Status updated successfully']);
    }

    public function destroy(DriverCommissionGroup $group)
    {
        if (env('APP_FOR') == 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        if ($group->drivers()->exists()) {
            return response()->json([
                'alertMessage' => 'This group still has drivers assigned. Move them out before deleting it.',
            ], 422);
        }

        $group->delete();

        return response()->json(['successMessage' => 'Commission group deleted successfully']);
    }

    /**
     * Assign (or clear, with a null group) a commission group for many individual drivers at once.
     * Fleet/owner drivers are skipped: groups apply to individual drivers only.
     */
    public function bulkAssign(Request $request)
    {
        $data = $request->validate([
            'driver_ids' => 'required|array|min:1',
            'driver_ids.*' => 'integer',
            'commission_group_id' => 'nullable|exists:driver_commission_groups,id',
        ]);

        $updated = Driver::whereIn('id', $data['driver_ids'])
            ->whereNull('owner_id')
            ->update(['commission_group_id' => $data['commission_group_id'] ?? null]);

        return response()->json([
            'successMessage' => "Commission group updated for {$updated} driver(s).",
            'updated' => $updated,
        ]);
    }

    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'commission_type' => 'required|in:1,2',
            'commission_value' => 'required|numeric|min:0',
        ]);

        if ((int) $data['commission_type'] === 1 && $data['commission_value'] > 100) {
            abort(response()->json(['errors' => ['commission_value' => ['Percentage cannot exceed 100']]], 422));
        }

        return $data;
    }
}
