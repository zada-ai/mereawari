<?php

namespace Modules\Courier\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ManagesLandingCms;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Courier\Models\CourierCancellationReason;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierStop;

/**
 * @group Courier-Admin-Cancellation-Reasons
 *
 * The reasons customers can pick when they cancel a parcel job, and (same table, `driver` actor) the reasons a driver
 * can give when a stop cannot be completed: wording per language, whether a note is asked for. The built-in driver
 * reasons drive the call-out fee and the return trip, so they can be reworded but not removed or switched off.
 */
class CourierCancellationReasonController extends Controller
{
    use ManagesLandingCms;

    /** customer (cancellation-reasons) | driver (failure-reasons) */
    private function actor(): string
    {
        return request()->is('*/failure-reasons*') ? 'driver' : 'customer';
    }

    public function index(): Response
    {
        return Inertia::render('courier/admin/cancellation-reasons/index', [
            'actor' => $this->actor(),
            'reasons' => CourierCancellationReason::query()->with('translations')->where('actor', $this->actor())
                ->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (CourierCancellationReason $r) => $this->payload($r))->values(),
            'languages' => $this->cmsLanguages(),
            'default_locale' => $this->cmsDefaultLocale(),
            'ai_enabled' => $this->cmsAiEnabled(),
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request, new CourierCancellationReason(['actor' => $this->actor()]));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return $this->save($request, CourierCancellationReason::query()->where('actor', $this->actor())->findOrFail($id));
    }

    /** A reason that orders already carry is switched off instead, so those orders keep reading well. */
    public function destroy(int $id): JsonResponse
    {
        if ($this->isDemo()) {
            return $this->demoDenied();
        }

        $reason = CourierCancellationReason::query()->where('actor', $this->actor())->findOrFail($id);
        if ($reason->is_system) {
            return response()->json(['alertMessage' => 'This is a built-in reason that pay and return rules depend on, so it cannot be deleted.'], 422);
        }
        if ($this->used($reason) > 0) {
            return response()->json(['alertMessage' => 'Jobs use this reason, so it cannot be deleted. Switch it off instead.'], 422);
        }
        $reason->delete();

        return response()->json(['successMessage' => 'Reason deleted.']);
    }

    private function save(Request $request, CourierCancellationReason $reason): JsonResponse
    {
        if ($this->isDemo()) {
            return $this->demoDenied();
        }

        $locales = $this->cmsLocaleCodes();
        $default = $this->cmsDefaultLocale();
        $actor = $this->actor();

        // A built-in driver reason keeps its code, applicability and switch: the money rules look for it by name.
        if ($reason->exists && $reason->is_system) {
            $request->merge(['code' => $reason->code, 'applies_to' => $reason->applies_to, 'active' => true]);
        }

        $data = $request->validate([
            'code' => [
                'required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/',
                Rule::unique('courier_cancellation_reasons', 'code')->where('actor', $actor)->ignore($reason->id),
                // what older apps and dispatchers already send, and what the system records itself
                Rule::notIn($actor === 'driver' ? ['pickup_failed', 'job_cancelled'] : ['customer_cancelled', 'dispatcher_cancelled']),
            ],
            'applies_to' => [$actor === 'driver' ? 'required' : 'nullable', Rule::in(['both', 'pickup', 'dropoff'])],
            'requires_note' => ['boolean'],
            'active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'translations' => ['required', 'array'],
            'translations.*.label' => ['nullable', 'string', 'max:120'],
        ]);

        $labels = collect($data['translations'])
            ->filter(fn ($row, $locale) => in_array(strtolower((string) $locale), $locales, true))
            ->mapWithKeys(fn ($row, $locale) => [strtolower((string) $locale) => trim((string) ($row['label'] ?? ''))]);

        if (($labels[$default] ?? '') === '') {
            return response()->json(['alertMessage' => "A label in the default language ({$default}) is required."], 422);
        }

        DB::transaction(function () use ($reason, $data, $labels, $actor) {
            $reason->fill([
                'code' => $data['code'],
                'actor' => $actor,
                'applies_to' => $actor === 'driver' ? $data['applies_to'] : 'both',
                'requires_note' => (bool) ($data['requires_note'] ?? false),
                'active' => (bool) ($data['active'] ?? true),
                'sort_order' => $data['sort_order'] ?? 0,
            ])->save();

            $keep = [];
            foreach ($labels as $locale => $label) {
                if ($label === '') {
                    continue; // an empty language falls back to the default one
                }
                $reason->translations()->updateOrCreate(['locale' => $locale], ['label' => $label]);
                $keep[] = $locale;
            }
            $reason->translations()->whereNotIn('locale', $keep)->delete();
        });

        return response()->json(['successMessage' => 'Reason saved.', 'reason' => $this->payload($reason->fresh('translations'))]);
    }

    /** @return array<string, mixed> */
    private function payload(CourierCancellationReason $r): array
    {
        return [
            'id' => $r->id,
            'code' => $r->code,
            'applies_to' => $r->applies_to,
            'is_system' => (bool) $r->is_system,
            'requires_note' => (bool) $r->requires_note,
            'active' => (bool) $r->active,
            'sort_order' => (int) $r->sort_order,
            'used' => $this->used($r),
            'translations' => $r->translations->mapWithKeys(fn ($t) => [strtolower($t->locale) => ['label' => $t->label]])->all() ?: (object) [],
        ];
    }

    /** How many jobs (customer reasons) or failed stops (driver reasons) carry this reason. */
    private function used(CourierCancellationReason $r): int
    {
        return $r->actor === 'driver'
            ? CourierStop::query()->where('failure_reason_code', $r->code)->count()
            : CourierOrder::query()->where('cancellation_reason_code', $r->code)->count();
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
