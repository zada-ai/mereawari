<?php

namespace Modules\Courier\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Zone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Courier\Models\CourierPromoCode;
use Modules\Courier\Services\CourierPromoService;

/**
 * @group Courier-Admin-Promos
 *
 * Promo codes on the delivery fare. The platform funds the discount.
 */
class CourierPromoController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('courier/admin/promos/index', [
            'promos' => CourierPromoCode::query()
                ->withCount(['usages as used' => fn ($q) => $q->whereNull('released_at')])
                ->withSum(['usages as discounted' => fn ($q) => $q->whereNull('released_at')], 'discount_applied')
                ->latest()->get()->map(fn (CourierPromoCode $p) => $this->payload($p))->values(),
            'zones' => Zone::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request, new CourierPromoCode());
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return $this->save($request, CourierPromoCode::query()->findOrFail($id));
    }

    /** A code that has been used keeps its history: switch it off instead of deleting it. */
    public function destroy(int $id): JsonResponse
    {
        if ($this->isDemo()) {
            return $this->demoDenied();
        }

        $promo = CourierPromoCode::query()->findOrFail($id);
        if ($promo->usages()->exists()) {
            return response()->json(['alertMessage' => 'This code has been used, so it cannot be deleted. Switch it off instead.'], 422);
        }
        $promo->delete();

        return response()->json(['successMessage' => 'Promo code deleted.']);
    }

    private function save(Request $request, CourierPromoCode $promo): JsonResponse
    {
        if ($this->isDemo()) {
            return $this->demoDenied();
        }

        $request->merge(['code' => CourierPromoService::normalise((string) $request->input('code'))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('courier_promo_codes', 'code')->ignore($promo->id)],
            'description' => ['nullable', 'string', 'max:190'],
            'type' => ['required', Rule::in(['percent', 'flat'])],
            'value' => ['required', 'numeric', 'gt:0'],
            'min_fare' => ['nullable', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'gt:0'],
            'total_uses_limit' => ['nullable', 'integer', 'min:1'],
            'per_user_limit' => ['nullable', 'integer', 'min:1'],
            'first_order_only' => ['boolean'],
            'zone_id' => ['nullable', 'string', 'exists:zones,id'],
            'service_level' => ['nullable', Rule::in(['standard', 'express', 'scheduled'])],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'active' => ['boolean'],
        ]);

        if ($data['type'] === 'percent' && (float) $data['value'] > 100) {
            return response()->json(['message' => 'A percentage cannot be more than 100.', 'errors' => ['value' => ['A percentage cannot be more than 100.']]], 422);
        }

        $promo->fill($data + [
            'min_fare' => 0, 'first_order_only' => false, 'active' => true,
        ])->save();

        return response()->json(['successMessage' => 'Promo code saved.', 'promo' => $this->payload($promo->fresh())]);
    }

    /** @return array<string, mixed> */
    private function payload(CourierPromoCode $p): array
    {
        return [
            'id' => $p->id,
            'code' => $p->code,
            'description' => $p->description,
            'type' => $p->type,
            'value' => (float) $p->value,
            'min_fare' => (float) $p->min_fare,
            'max_discount' => $p->max_discount !== null ? (float) $p->max_discount : null,
            'total_uses_limit' => $p->total_uses_limit,
            'per_user_limit' => $p->per_user_limit,
            'first_order_only' => (bool) $p->first_order_only,
            'zone_id' => $p->zone_id,
            'service_level' => $p->service_level,
            'starts_at' => $p->starts_at?->format('Y-m-d\TH:i'),
            'ends_at' => $p->ends_at?->format('Y-m-d\TH:i'),
            'active' => (bool) $p->active,
            'used' => (int) ($p->used ?? $p->activeUsages()->count()),
            'discounted' => round((float) ($p->discounted ?? $p->activeUsages()->sum('discount_applied')), 2),
        ];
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
