<?php

namespace Modules\Courier\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\VehicleType;
use App\Models\Admin\Zone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Courier\Models\CourierPricingRule;
use Modules\Courier\Models\CourierSizeTier;

/**
 * @group Courier-Admin-Pricing
 *
 * Pricing rules (base + per km + per extra stop) and parcel size tiers.
 */
class CourierPricingController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('courier/admin/pricing/index', [
            'rules' => CourierPricingRule::query()->orderByRaw('zone_id is null desc')->orderBy('service_level')->get(),
            'tiers' => CourierSizeTier::query()->orderBy('sort_order')->orderBy('id')->get(),
            'zones' => Zone::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'vehicle_types' => VehicleType::query()->orderBy('name')->get(['id', 'name']),
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function storeRule(Request $request): JsonResponse
    {
        return $this->saveRule($request, new CourierPricingRule());
    }

    public function updateRule(Request $request, int $id): JsonResponse
    {
        return $this->saveRule($request, CourierPricingRule::query()->findOrFail($id));
    }

    public function destroyRule(int $id): JsonResponse
    {
        if ($this->isDemo()) {
            return $this->demoDenied();
        }
        CourierPricingRule::query()->findOrFail($id)->delete();

        return response()->json(['successMessage' => 'Pricing rule deleted.']);
    }

    public function storeTier(Request $request): JsonResponse
    {
        return $this->saveTier($request, new CourierSizeTier());
    }

    public function updateTier(Request $request, int $id): JsonResponse
    {
        return $this->saveTier($request, CourierSizeTier::query()->findOrFail($id));
    }

    public function destroyTier(int $id): JsonResponse
    {
        if ($this->isDemo()) {
            return $this->demoDenied();
        }
        // Parcels keep their price history; the FK nulls out their tier link.
        CourierSizeTier::query()->findOrFail($id)->delete();

        return response()->json(['successMessage' => 'Size tier deleted.']);
    }

    private function saveRule(Request $request, CourierPricingRule $rule): JsonResponse
    {
        if ($this->isDemo()) {
            return $this->demoDenied();
        }

        $data = $request->validate([
            'zone_id' => ['nullable', 'string', 'exists:zones,id'],
            'vehicle_type_id' => ['nullable', 'string', 'exists:vehicle_types,id'],
            'service_level' => ['required', Rule::in(['standard', 'express'])],
            'base_fare' => ['required', 'numeric', 'min:0'],
            'base_distance_km' => ['required', 'numeric', 'min:0'],
            'per_km_fare' => ['required', 'numeric', 'min:0'],
            'per_extra_stop_fare' => ['required', 'numeric', 'min:0'],
            'min_fare' => ['required', 'numeric', 'min:0'],
            'express_multiplier' => ['required', 'numeric', 'min:1', 'max:10'],
            'platform_commission_percent' => ['required', 'numeric', 'between:0,100'],
            'cod_fee_percent' => ['required', 'numeric', 'between:0,100'],
            'active' => ['boolean'],
        ]);

        // MySQL treats NULLs as distinct in a unique index, so enforce one rule per scope here.
        $duplicate = CourierPricingRule::query()
            ->where('service_level', $data['service_level'])
            ->where('zone_id', $data['zone_id'] ?? null)
            ->where('vehicle_type_id', $data['vehicle_type_id'] ?? null)
            ->when($rule->exists, fn ($q) => $q->where('id', '!=', $rule->id))
            ->exists();

        if ($duplicate) {
            return response()->json(['alertMessage' => 'A pricing rule already exists for this zone, vehicle type and service level.'], 422);
        }

        $rule->fill($data + ['active' => true])->save();

        return response()->json(['successMessage' => 'Pricing rule saved.', 'rule' => $rule->fresh()]);
    }

    private function saveTier(Request $request, CourierSizeTier $tier): JsonResponse
    {
        if ($this->isDemo()) {
            return $this->demoDenied();
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('courier_size_tiers', 'code')->ignore($tier->id)],
            'name' => ['required', 'string', 'max:60'],
            'max_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'max_length_cm' => ['nullable', 'integer', 'min:0'],
            'max_width_cm' => ['nullable', 'integer', 'min:0'],
            'max_height_cm' => ['nullable', 'integer', 'min:0'],
            'fare_amount' => ['required', 'numeric', 'min:0'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'active' => ['boolean'],
        ]);

        $tier->fill($data + ['sort_order' => 0, 'active' => true])->save();

        return response()->json(['successMessage' => 'Size tier saved.', 'tier' => $tier->fresh()]);
    }

    private function isDemo(): bool
    {
        return env('APP_FOR') === 'demo';
    }

    private function demoDenied(): JsonResponse
    {
        return response()->json(['alertMessage' => 'You are not Authorized'], 403);
    }
}
