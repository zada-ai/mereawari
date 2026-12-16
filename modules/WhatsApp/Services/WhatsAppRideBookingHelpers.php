<?php

namespace Modules\WhatsApp\Services;

use App\Base\Constants\Masters\UserType;
use App\Models\Country;
use App\Models\Request\Request as RideRequest;
use App\Models\User;
use App\Services\Maps\MapProviderFactory;
use App\Services\Rides\RideEventLogger;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Database;
use Modules\WhatsApp\Models\WhatsAppSession;
use Throwable;

/**
 * Transport-agnostic helpers shared by WhatsApp taxi and delivery booking services.
 */
trait WhatsAppRideBookingHelpers
{
    /**
     * @return array{lat: float, lng: float, address: string}|null
     */
    public function resolvePlace(mixed $raw): ?array
    {
        if (is_array($raw) && isset($raw['latitude'], $raw['longitude'])) {
            $lat = (float) $raw['latitude'];
            $lng = (float) $raw['longitude'];
            $address = (string) ($raw['address'] ?? $raw['name'] ?? '');

            if ($address === '') {
                $place = MapProviderFactory::active()->reverseGeocode($lat, $lng);
                $address = $place?->address
                    ?? $place?->name
                    ?? round($lat, 5).', '.round($lng, 5);
            }

            return ['lat' => $lat, 'lng' => $lng, 'address' => $address];
        }

        $text = trim((string) (is_string($raw) ? $raw : ''));
        if ($text === '') {
            return null;
        }

        if (preg_match('/^\s*(-?\d+\.?\d*)\s*,\s*(-?\d+\.?\d*)\s*$/', $text, $m)) {
            return $this->resolvePlace([
                'latitude' => (float) $m[1],
                'longitude' => (float) $m[2],
            ]);
        }

        $place = MapProviderFactory::active()->geocode($text);
        if (! $place || $place->lat === null || $place->lng === null) {
            return null;
        }

        return [
            'lat' => (float) $place->lat,
            'lng' => (float) $place->lng,
            'address' => (string) ($place->address ?? $place->name ?? $text),
        ];
    }

    public function resolveOrCreateUser(string $phone, ?string $name = null): User
    {
        $normalized = preg_replace('/\D+/', '', $phone) ?? $phone;

        $user = User::query()
            ->belongsToRole('user')
            ->where(function ($q) use ($normalized) {
                $q->where('mobile', $normalized)
                    ->orWhere('mobile', ltrim($normalized, '0'))
                    ->orWhere('mobile', '+'.$normalized);
            })
            ->first();

        if ($user) {
            if ($name && blank($user->name)) {
                $user->name = $name;
                $user->save();
            }
            if (blank($user->ride_otp)) {
                $user->ride_otp = rand(1111, 9999);
                $user->save();
            }

            return $user;
        }

        [$country, $localMobile] = $this->splitPhoneCountry($normalized);

        $user = User::query()->create([
            'name' => $name ?: 'WhatsApp User',
            'mobile' => $normalized,
            'country' => $country?->id,
            'ride_otp' => rand(1111, 9999),
        ]);
        $user->attachRole('user');

        Log::channel('whatsapp')->info('Created user from WhatsApp', [
            'user_id' => $user->id,
            'mobile' => $normalized,
            'local_guess' => $localMobile,
        ]);

        return $user;
    }

    public function activeRideForUser(int $userId): ?RideRequest
    {
        return RideRequest::query()
            ->with(['requestPlace', 'driverDetail.user', 'zoneType.vehicleType', 'requestBill'])
            ->where('user_id', $userId)
            ->where('is_cancelled', false)
            ->where('is_completed', false)
            ->latest('created_at')
            ->first();
    }

    public function findRideForUser(int $userId, string $requestId): ?RideRequest
    {
        return RideRequest::query()
            ->with(['requestPlace', 'driverDetail.user', 'zoneType.vehicleType', 'requestBill'])
            ->where('user_id', $userId)
            ->where('id', $requestId)
            ->first();
    }

    public function formatRideStatus(RideRequest $ride): string
    {
        $vehicle = $ride->zoneType?->vehicleType?->name ?? 'Ride';
        $lines = [
            "Ride {$ride->request_number}",
            "Vehicle: {$vehicle}",
            'From: '.($ride->requestPlace?->pick_address ?? '—'),
            'To: '.($ride->requestPlace?->drop_address ?? '—'),
        ];

        if ($ride->is_cancelled) {
            $lines[] = 'Status: Cancelled';
        } elseif ($ride->is_completed) {
            $total = $ride->requestBill?->total_amount;
            $lines[] = 'Status: Completed';
            if ($total !== null) {
                $lines[] = 'Fare: '.($ride->requested_currency_symbol ?? '').$total;
            }
        } elseif ($ride->is_trip_start) {
            $lines[] = 'Status: On trip';
        } elseif ($ride->is_driver_arrived) {
            $lines[] = 'Status: Driver arrived';
        } elseif ($ride->is_driver_started) {
            $lines[] = 'Status: Driver on the way';
        } elseif ($ride->driver_id) {
            $lines[] = 'Status: Driver accepted';
        } else {
            $lines[] = 'Status: Searching for driver';
        }

        if ($ride->driverDetail) {
            $lines[] = 'Driver: '.$ride->driverDetail->name;
            if ($ride->driverDetail->mobile ?? $ride->driverDetail->user?->mobile) {
                $lines[] = 'Driver phone: '.($ride->driverDetail->mobile ?? $ride->driverDetail->user?->mobile);
            }
        }

        if ($ride->ride_otp && ! $ride->is_completed && ! $ride->is_cancelled) {
            $lines[] = 'OTP: '.$ride->ride_otp;
        }

        if ($ride->request_eta_amount && ! $ride->is_completed) {
            $lines[] = 'Est. fare: '.($ride->requested_currency_symbol ?? '').$ride->request_eta_amount;
        }

        if (! $ride->is_cancelled && ! $ride->is_completed) {
            $lines[] = 'Track live: '.$this->trackUrl($ride);
        }

        return implode("\n", $lines);
    }

    public function trackUrl(RideRequest $ride): string
    {
        return url('/track/request/'.$ride->id);
    }

    public function invoiceUrl(RideRequest $ride): string
    {
        return url('/download-user-invoice/'.$ride->id);
    }

    public function formatInvoiceMessage(RideRequest $ride): string
    {
        $number = $ride->request_number ?? $ride->id;
        $total = $ride->requestBill?->total_amount;
        $symbol = $ride->requested_currency_symbol ?? '';
        $lines = ["Invoice for ride {$number}:"];

        if ($total !== null) {
            $lines[] = 'Total: '.$symbol.$total;
        }

        if ($ride->is_paid) {
            $lines[] = 'Payment: Received';
        } elseif ($ride->is_completed) {
            $lines[] = 'Payment: Pending';
        }

        $lines[] = 'Download: '.$this->invoiceUrl($ride);

        return implode("\n", $lines);
    }

    public function cancelRide(User $user, RideRequest $ride, ?string $reason = null): RideRequest
    {
        if ($ride->user_id !== $user->id) {
            throw new \RuntimeException('You are not allowed to cancel this ride.');
        }

        if ($ride->is_completed || $ride->is_cancelled) {
            throw new \RuntimeException('This ride can no longer be cancelled.');
        }

        if ($ride->is_trip_start) {
            throw new \RuntimeException('Trip already started. Please contact support to cancel.');
        }

        $ride->update([
            'is_cancelled' => true,
            'reason' => null,
            'custom_reason' => $reason ?: 'Cancelled via WhatsApp',
            'cancel_method' => UserType::USER,
            'cancelled_at' => date('Y-m-d H:i:s'),
        ]);

        RideEventLogger::log(
            $ride->id,
            'cancelled',
            'whatsapp',
            (int) $user->id,
            ['source' => 'whatsapp', 'reason' => $reason]
        );

        $driver = $ride->driverDetail;
        if (! $driver) {
            $meta = $ride->requestMeta()->where('active', true)->first();
            $driver = $meta?->driver;
        }

        if ($driver) {
            $driver->available = true;
            $driver->occupied_seats = 0;
            $driver->save();

            try {
                \App\Helpers\Rides\SyncDriverFirebaseAvailability::syncWhenFreed(
                    (int) $driver->id,
                    (string) $ride->id,
                    $this->database
                );
            } catch (Throwable $e) {
                // non-fatal
            }
        }

        $ride->requestMeta()->delete();

        try {
            $this->database->getReference('requests/'.$ride->id)->update([
                'is_cancelled' => true,
                'cancelled_by_user' => true,
            ]);
            $this->database->getReference('requests/'.$ride->id)->remove();
            $this->database->getReference('request-meta/'.$ride->id)->remove();
        } catch (Throwable $e) {
            Log::channel('whatsapp')->warning('Firebase cleanup after WA cancel failed', [
                'request_id' => $ride->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $ride->fresh(['userDetail', 'requestBill', 'requestPlace', 'zoneType.vehicleType']);
    }

    public function bindRequestToSession(WhatsAppSession $session, RideRequest $ride): void
    {
        $this->sessions->setVariable($session, 'request_id', $ride->id);
        $meta = $session->meta ?? [];
        $meta['active_request_id'] = $ride->id;
        $session->update(['meta' => $meta, 'user_id' => $session->user_id ?: $ride->user_id]);
    }

    /**
     * @return array{0: ?Country, 1: string}
     */
    protected function splitPhoneCountry(string $digits): array
    {
        $countries = Country::query()
            ->whereNotNull('dial_code')
            ->get()
            ->sortByDesc(fn (Country $c) => strlen(preg_replace('/\D+/', '', (string) $c->dial_code) ?? ''));

        foreach ($countries as $country) {
            $code = preg_replace('/\D+/', '', (string) $country->dial_code) ?? '';
            if ($code !== '' && str_starts_with($digits, $code)) {
                return [$country, substr($digits, strlen($code)) ?: $digits];
            }
        }

        return [Country::query()->first(), $digits];
    }
}
