<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Models\PharmacyCancellationFeeRule;
use Modules\Pharmacy\Models\PharmacyCancellationPolicy;
use Modules\Pharmacy\Models\PharmacyCancellationReason;

/**
 * @group Pharmacy-Admin-Cancellation-Policy
 *
 * View and edit the default pharmacy cancellation policy (free-cancel window,
 * driver/store compensation), its per-stage fee rules, and cancellation reasons.
 * v1 manages a single default policy record — no multi-policy assignment UI,
 * matching the seeded-default-only design.
 */
class CancellationPolicyController extends Controller
{
    public function index(): Response
    {
        $policy = PharmacyCancellationPolicy::query()
            ->where('is_default', true)
            ->with(['feeRules' => fn ($q) => $q->orderBy('sort_order')])
            ->first()
            ?? PharmacyCancellationPolicy::query()
                ->with(['feeRules' => fn ($q) => $q->orderBy('sort_order')])
                ->first();

        $reasons = PharmacyCancellationReason::query()
            ->orderBy('actor')
            ->orderBy('sort_order')
            ->get(['id', 'code', 'actor', 'label', 'analytics_tag', 'requires_note', 'is_active', 'sort_order']);

        return Inertia::render('pharmacy-delivery/admin/cancellation-policies/index', [
            'policy' => $policy,
            'reasons' => $reasons,
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $policy = PharmacyCancellationPolicy::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'free_cancel_seconds' => 'required|integer|min:0',
            'soft_after_accept_seconds' => 'required|integer|min:0',
            'accept_timeout_mins' => 'required|integer|min:1',
            'allow_until_picked_up' => 'nullable|boolean',
            'driver_comp_assigned' => 'required|numeric|min:0',
            'driver_comp_arrived' => 'required|numeric|min:0',
            'store_comp_preparing_pct' => 'required|numeric|min:0|max:100',
            'store_penalty_amount' => 'required|numeric|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $validated['allow_until_picked_up'] = filter_var($request->input('allow_until_picked_up', true), FILTER_VALIDATE_BOOLEAN);
        $validated['is_active'] = filter_var($request->input('is_active', true), FILTER_VALIDATE_BOOLEAN);

        $policy->update($validated);

        return response()->json(['successMessage' => 'Cancellation policy updated successfully.', 'policy' => $policy->fresh(['feeRules'])], 201);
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

        $rule = PharmacyCancellationFeeRule::query()->findOrFail($id);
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

        $reason = PharmacyCancellationReason::query()->findOrFail($id);
        $reason->update($validated);

        return response()->json([
            'successMessage' => 'Reason updated.',
            'reason' => $reason->fresh(),
        ]);
    }
}
