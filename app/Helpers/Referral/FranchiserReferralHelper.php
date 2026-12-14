<?php

namespace App\Helpers\Referral;

use App\Models\Admin\FranchiseEarning;
use App\Models\Admin\Owner;

class FranchiserReferralHelper
{
    public static function checkAndApplyFranchiserReferral($driverId)
    {
        Owner::evaluateReferralRewardForDriver((int) $driverId);
    }

    public static function getTotalReferralEarnings($franchiserId)
    {
        return FranchiseEarning::sumForFranchiser((int) $franchiserId);
    }

    public static function getApprovedReferralEarnings($franchiserId)
    {
        return FranchiseEarning::sumForFranchiser((int) $franchiserId, 'approved');
    }

    public static function getPendingReferralEarnings($franchiserId)
    {
        return FranchiseEarning::sumForFranchiser((int) $franchiserId, 'pending');
    }
}
