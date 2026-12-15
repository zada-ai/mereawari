<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Models\FoodCancellationFeeRule;
use Modules\FoodDelivery\Models\FoodCancellationPolicy;
use Modules\FoodDelivery\Models\FoodCancellationReason;

/**
 * @group Food-Admin-CancellationPolicy
 *
 * Manage default cancellation policy, fee rules, and cancellation reasons.
 */
class FoodCancellationPolicyController extends Controller
{
    /**
     * Render the cancellation policies admin Inertia page with policy and reasons.
     */
    public function index(): Response
    {
        $policy = FoodCancellationPolicy::query()
            ->where('is_default', true)
            ->with(['feeRules' => fn ($q) => $q->orderBy('sort_order')])
            ->first()
            ?? FoodCancellationPolicy::query()
                ->with(['feeRules' => fn ($q) => $q->orderBy('sort_order')])
                ->first();

        $reasons = FoodCancellationReason::query()
            ->orderBy('actor')
            ->orderBy('sort_order')
            ->get(['id', 'code', 'actor', 'label', 'analytics_tag', 'requires_note', 'is_active', 'sort_order']);

        return Inertia::render('food-delivery/admin/cancellation-policies/index', [
            'policy' => $policy,
            'reasons' => $reasons,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Update the selected cancellation policy timing and compensation fields.
     */
    public function updatePolicy(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id' => ['required', 'uuid'],
            'free_cancel_seconds' => ['required', 'integer', 'min:0'],
            'soft_after_accept_seconds' => ['required', 'integer', 'min:0'],
            'accept_timeout_mins' => ['required', 'integer', 'min:1'],
            'allow_until_picked_up' => ['required', 'boolean'],
            'driver_comp_assigned' => ['required', 'numeric', 'min:0'],
            'driver_comp_arrived' => ['required', 'numeric', 'min:0'],
            'is_active' => ['required', 'boolean'],
        ]);

        $policy = FoodCancellationPolicy::query()->findOrFail($validated['id']);
        $policy->update($validated);

        return response()->json([
            'successMessage' => 'Cancellation policy updated.',
            'policy' => $policy->fresh(['feeRules']),
        ]);
    }

    /**
     * Update a single cancellation fee rule (type, value, caps, refund %).
     */
    public function updateFeeRule(Request $request, string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'fee_type' => ['required', 'string', 'in:fixed,percent,multiplier'],
            'fee_value' => ['required', 'numeric', 'min:0'],
            'fee_cap' => ['nullable', 'numeric', 'min:0'],
            'delivery_refund_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['required', 'boolean'],
            'warning_key' => ['nullable', 'string', 'max:100'],
        ]);

        $rule = FoodCancellationFeeRule::query()->findOrFail($id);
        $rule->update($validated);

        return response()->json([
            'successMessage' => 'Fee rule updated.',
            'rule' => $rule->fresh(),
        ]);
    }

    /**
     * Update a cancellation reason label, flags, and sort order.
     */
    public function updateReason(Request $request, string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
            'requires_note' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0'],
        ]);

        $reason = FoodCancellationReason::query()->findOrFail($id);
        $reason->update($validated);

        return response()->json([
            'successMessage' => 'Reason updated.',
            'reason' => $reason->fresh(),
        ]);
    }
}
