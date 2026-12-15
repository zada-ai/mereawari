<?php

namespace App\Http\Controllers\Api\V1;

use App\Base\Constants\Auth\Role;
use App\Http\Controllers\ApiController;
use App\Models\User;
use Illuminate\Validation\UnauthorizedException;

abstract class BaseController extends ApiController
{
    public static function rideStepTag(int $step): string
    {
        return '[Ride STEP ' . $step . ']';
    }

    protected function logRideStep(int $step, string $message, array $context = [], string $level = 'info'): void
    {
        \Illuminate\Support\Facades\Log::channel(ride_debug_channel())
            ->{$level}(ride_step_prefix($step) . ' ' . $message, $context);
    }

    protected function respondWithZoneList($zones)
    {
        return $this->respondOk(
            $zones->map(fn($z) => ['id' => $z->id, 'name' => $z->name])->values()
        );
    }

    protected function validateAdmin()
    {
        $user = auth()->user();

        if (!$user) {
            throw new UnauthorizedException('The user does not has enough access to access the functions.');
        } else {
            //  check his role if master / sub-user
            if ($user->hasRole(Role::adminRoles())) {
                $this->user = $user;
            } else {
                throw new UnauthorizedException('The user does not has enough access to access the functionsssss.');
            }
        }
    }
}
