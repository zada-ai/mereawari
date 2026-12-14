<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Closure;
use Inertia\Inertia;


class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     * @param  \Illuminate\Http\Request  $request
     * @return string|null
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Defines the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return array_merge(parent::share($request), [
            'type' => $user && $user->owner ? (int) $user->owner->owner_type : null,

            'auth' => [
                'user' => fn () => $user ? [
                    'id'               => $user->id,
                    'name'             => $user->name,
                    'email'            => $user->email,
                    'mobile'           => $user->mobile,
                    'profile_picture'  => $user->profile_picture,
                    'ownerType'        => (int) optional($user->owner)->owner_type,
                    'ownerid'          => optional($user->owner)->id ?? null,
                    'can_edit_approve' => (int) optional($user->owner)->can_edit_approve === 1,
                    'is_super_admin'   => $user->hasRole('super-admin'),
                ] : null,
            ],

            'flash' => [
                'successMessage' => $request->session()->get('successMessage'),
                'error' => $request->session()->get('error'),
            ],
        ]);
    }




}
