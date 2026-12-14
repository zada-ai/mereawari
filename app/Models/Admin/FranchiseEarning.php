<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Traits\HasActive;


class FranchiseEarning extends Model
{
    use HasActive;
    protected $table = 'franchise_earnings';

    protected $guarded = ['id'];

    public static function hasReferralRewardFor(int $franchiserId, int $driverId): bool
    {
        return self::where('franchise_id', $franchiserId)
            ->where('driver_id', $driverId)
            ->where('type', 'referral_reward')
            ->exists();
    }

    public static function awardReferral(Owner $franchiser, Driver $driver, $amount, int $requiredRides): self
    {
        $earning = self::create([
            'franchise_id' => $franchiser->id,
            'driver_id' => $driver->id,
            'amount' => $amount,
            'type' => 'referral_reward',
            'description' => "Referral reward for driver {$driver->user->name} completing {$requiredRides} rides",
            'status' => 'approved',
        ]);
        $franchiser->increment('owner_wallet', $amount);
        return $earning;
    }

    public static function sumForFranchiser(int $franchiserId, ?string $status = null): float
    {
        $q = self::where('franchise_id', $franchiserId)->where('type', 'referral_reward');
        if ($status !== null) {
            $q->where('status', $status);
        }
        return (float) $q->sum('amount');
    }
}
