<?php

namespace Modules\Courier\Services;

use Illuminate\Support\Collection;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierCancellationReason;

/**
 * @group Courier-Service-Cancellation-Reason
 *
 * The reasons a customer can give for cancelling, and the check that what the app sends is one of them.
 *
 * Old app builds send the fixed code `customer_cancelled` (or nothing); that is still accepted, so nothing breaks
 * before an app update. Once the admin makes a reason required, nothing is accepted without one.
 */
class CourierCancellationReasonService
{
    /** What apps that predate the reason list always send. */
    public const LEGACY_CODE = 'customer_cancelled';

    public function __construct(private readonly CourierSettingsService $settings)
    {
    }

    public function required(): bool
    {
        return $this->settings->bool('courier_cancel_reason_required', false);
    }

    /** @return Collection<int, CourierCancellationReason> */
    public function active(string $actor = 'customer'): Collection
    {
        return CourierCancellationReason::query()->with('translations')
            ->where('actor', $actor)->where('active', true)->orderBy('sort_order')->orderBy('id')->get();
    }

    /** @return list<array{code: string, label: string, requires_note: bool}> */
    public function payloads(string $actor = 'customer'): array
    {
        return $this->active($actor)->map(fn (CourierCancellationReason $r) => [
            'code' => $r->code,
            'label' => $r->label(),
            'requires_note' => (bool) $r->requires_note,
        ])->values()->all();
    }

    /**
     * Check what a customer sent when cancelling.
     *
     * @return array{code: string, note: ?string}
     *
     * @throws CourierException
     */
    public function resolveForCustomer(?string $code, ?string $note): array
    {
        $code = trim((string) $code);
        $note = $note !== null ? trim($note) : null;
        $note = ($note !== null && $note !== '') ? mb_substr($note, 0, 255) : null;

        if ($code === '' || $code === self::LEGACY_CODE) {
            if ($this->required()) {
                throw new CourierException('cancel_reason_required', 'Please choose a reason for cancelling.');
            }

            return ['code' => self::LEGACY_CODE, 'note' => $note];
        }

        $reason = $this->active()->firstWhere('code', $code);
        if (! $reason) {
            throw new CourierException('invalid_cancel_reason', 'That is not a valid reason for cancelling.');
        }
        if ($reason->requires_note && ($note === null || mb_strlen($note) < 3)) {
            throw new CourierException('cancel_note_required', 'Please tell us a little more.');
        }

        return ['code' => $reason->code, 'note' => $note];
    }

    /** The label of a reason code (inactive ones too, so old orders still read well), or null for an unknown code. */
    public function labelFor(?string $code, ?string $locale = null, string $actor = 'customer'): ?string
    {
        if (! $code) {
            return null;
        }

        return CourierCancellationReason::query()->with('translations')->where('actor', $actor)->where('code', $code)->orderByDesc('active')->first()?->label($locale);
    }

    // ---- what a driver says when a stop cannot be completed -----------------------------------

    /** @return list<array{code: string, label: string, applies_to: string, requires_note: bool}> the reasons the app offers */
    public function driverPayloads(): array
    {
        return $this->active('driver')->map(fn (CourierCancellationReason $r) => [
            'code' => $r->code,
            'label' => $r->label(),
            'applies_to' => $r->applies_to,
            'requires_note' => (bool) $r->requires_note,
        ])->values()->all();
    }

    /**
     * Check the reason a driver sent for a stop that failed. Any reason that exists for that kind of stop is
     * accepted, active or not, so a driver on an out-of-date list is never stuck at the door; unknown codes are not.
     * A note is only enforced for reasons an admin added (the built-in ones predate it, and old apps send none).
     *
     * @throws CourierException
     */
    public function assertDriverReason(string $code, ?string $note, string $stopType): void
    {
        $reason = CourierCancellationReason::query()->where('actor', 'driver')->where('code', $code)->first();

        // The built-in reasons are accepted at any stop (money rules key on the code, and old apps are not picky);
        // a reason an admin added only counts where it is offered.
        if (! $reason || (! $reason->is_system && ! $reason->appliesToStop($stopType))) {
            throw new CourierException('invalid_failure_reason', 'That is not a valid reason for this stop.');
        }
        if (! $reason->is_system && $reason->requires_note && mb_strlen(trim((string) $note)) < 3) {
            throw new CourierException('failure_note_required', 'Please add a short note.');
        }
    }
}
