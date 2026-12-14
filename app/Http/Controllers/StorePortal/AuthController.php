<?php

namespace App\Http\Controllers\StorePortal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AdminLoginRequest;
use App\Services\StorePortal\StorePortalRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @group Store-Portal-Auth
 *
 * Single merchant login shared across every module's store portal. Checks the
 * given email/password against each registered module's owner/staff records
 * (via StorePortalRegistry) and redirects into whichever module recognizes it.
 */
class AuthController extends Controller
{
    public function __construct(private readonly StorePortalRegistry $registry)
    {
    }

    /**
     * Render the shared store portal login page, or redirect if already authenticated
     * and recognized by exactly one ready module.
     */
    public function showLogin(): Response|RedirectResponse
    {
        if (auth()->check()) {
            $email = auth()->user()->email;
            $matches = $this->readyModuleMatchesForEmail($email);

            if (count($matches) === 1) {
                return redirect()->route($matches[0]['dashboard_route']);
            }
        }

        return Inertia::render('store-portal/login');
    }

    /**
     * Authenticate against every registered module in turn; the first module that
     * recognizes the email (owner or staff record) decides the outcome.
     */
    public function login(AdminLoginRequest $request): JsonResponse
    {
        $email = $request->email;
        $password = $request->password;
        $remember = $request->boolean('remember');

        foreach ($this->registry->modules() as $moduleKey => $descriptor) {
            if (! $this->registry->emailBelongsToModule($moduleKey, $email)) {
                continue;
            }

            if (empty($descriptor['ready'])) {
                return response()->json([
                    'status' => 'failed',
                    'errors' => ['email' => ['This store portal is not available yet. Please check back soon.']],
                ], 422);
            }

            $controllerClass = $descriptor['auth_controller'] ?? null;

            if (! $controllerClass || ! class_exists($controllerClass)) {
                return response()->json([
                    'status' => 'failed',
                    'errors' => ['email' => ['This store portal is not available right now.']],
                ], 422);
            }

            $result = app($controllerClass)->attemptPortalLogin($email, $password, $remember);

            if ($result === null) {
                // Registry said this module recognizes the email, but the module's own
                // controller disagrees (should not happen unless the two drift out of
                // sync) — treat as "not found" rather than silently trying more modules.
                break;
            }

            if (! $result['success']) {
                return response()->json([
                    'status' => 'failed',
                    'errors' => $result['errors'],
                ], 422);
            }

            return response()->json([
                'success' => true,
                'message' => 'success',
                'redirect' => route($descriptor['dashboard_route']),
            ]);
        }

        return response()->json([
            'status' => 'failed',
            'errors' => ['email' => ['These credentials do not match our records.']],
        ], 422);
    }

    /**
     * @return list<array{module: string, dashboard_route: string}>
     */
    private function readyModuleMatchesForEmail(string $email): array
    {
        $matches = [];

        foreach ($this->registry->modules() as $moduleKey => $descriptor) {
            if (empty($descriptor['ready'])) {
                continue;
            }

            if ($this->registry->emailBelongsToModule($moduleKey, $email)) {
                $matches[] = ['module' => $moduleKey, 'dashboard_route' => $descriptor['dashboard_route']];
            }
        }

        return $matches;
    }
}
