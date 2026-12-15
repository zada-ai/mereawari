<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Models\EcommerceCancellationFeeRule;
use Modules\Ecommerce\Models\EcommerceCancellationPolicy;
use Modules\Ecommerce\Services\EcommerceAdminAudit;

/**
 * @group Ecommerce-Admin-Cancellation-Policy
 *
 * The default cancellation policy (free windows, whether a customer may still cancel once the parcel is packed, the
 * courier's payment) and its fee rule per stage, like the Food and Grocery pages. One policy; edits apply to every
 * cancellation from then on. Money rules, so changing them needs the finance permission and is written to the audit log.
 */
class CancellationPolicyController extends Controller
{
    public function index(): Response
    {
        $policy = EcommerceCancellationPolicy::query()->orderByDesc('is_default')->with(['feeRules' => fn ($q) => $q->orderBy('sort_order')])->first();

        return Inertia::render('ecommerce/admin/cancellation-policies/index', [
            'policy' => $policy,
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $policy = EcommerceCancellationPolicy::query()->findOrFail($id);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'free_cancel_seconds' => 'required|integer|min:0|max:86400',
            'soft_after_confirm_seconds' => 'required|integer|min:0|max:86400',
            'allow_until_picked_up' => 'required|boolean',
            'driver_comp_assigned' => 'required|numeric|min:0',
            'is_active' => 'required|boolean',
        ]);
        $policy->update($validated);
        EcommerceAdminAudit::record('cancellation_policy_update', 'cancellation_policy', $policy->id, null, $validated);

        return response()->json(['successMessage' => 'Cancellation policy updated.', 'policy' => $policy->fresh('feeRules')], 201);
    }

    public function updateFeeRule(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'fee_type' => ['required', 'in:fixed,percent'],
            'fee_value' => ['required', 'numeric', 'min:0', 'max:100000'],
            'fee_cap' => ['nullable', 'numeric', 'min:0'],
            'delivery_refund_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['required', 'boolean'],
        ]);
        if ($validated['fee_type'] === 'percent' && $validated['fee_value'] > 100) {
            return response()->json(['alertMessage' => 'A percentage fee cannot be more than 100.'], 422);
        }

        $rule = EcommerceCancellationFeeRule::query()->findOrFail($id);
        $rule->update($validated);
        EcommerceAdminAudit::record('cancellation_fee_rule_update', 'cancellation_fee_rule', $rule->id, null, $validated + ['stage' => $rule->stage]);

        return response()->json(['successMessage' => 'Fee rule updated.', 'rule' => $rule->fresh()]);
    }
}
