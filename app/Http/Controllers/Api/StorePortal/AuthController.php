<?php

namespace App\Http\Controllers\Api\StorePortal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AdminLoginRequest;
use App\Services\StorePortal\StorePortalRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Store-Portal-Api-Auth
 *
 * Single Sanctum-token merchant login shared across every module's mobile
 * store app. Checks the given email/password against each registered
 * module's owner/staff records (via StorePortalRegistry) and issues a token
 * from whichever module recognizes it — mirrors the shared web session login
 * (App\Http\Controllers\StorePortal\AuthController) but for mobile clients.
 */
class AuthController extends Controller
{
    public function __construct(private readonly StorePortalRegistry $registry)
    {
    }

    /**
     * Authenticate against every registered module in turn; the first module
     * that recognizes the email (owner or staff record) decides the outcome.
     * On success the response carries the winning module's key as `vertical`
     * so the mobile client knows which local session/UI to activate.
     */
    public function login(AdminLoginRequest $request): JsonResponse
    {
        $email = $request->email;
        $password = $request->password;

        foreach ($this->registry->modules() as $moduleKey => $descriptor) {
            if (! $this->registry->emailBelongsToModule($moduleKey, $email)) {
                continue;
            }

            if (empty($descriptor['ready'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'This store portal is not available yet. Please check back soon.',
                    'errors' => ['email' => ['This store portal is not available yet. Please check back soon.']],
                ], 422);
            }

            $controllerClass = $descriptor['api_auth_controller'] ?? null;

            if (! $controllerClass || ! class_exists($controllerClass)) {
                return response()->json([
                    'success' => false,
                    'message' => 'This store portal is not available right now.',
                    'errors' => ['email' => ['This store portal is not available right now.']],
                ], 422);
            }

            $result = app($controllerClass)->attemptPortalLogin($email, $password);

            if ($result === null) {
                // Registry said this module recognizes the email, but the module's own
                // controller disagrees (should not happen unless the two drift out of
                // sync) — treat as "not found" rather than silently trying more modules.
                break;
            }

            if (! $result['success']) {
                return response()->json($result, 422);
            }

            return response()->json(array_merge($result, ['vertical' => $moduleKey]));
        }

        return response()->json([
            'success' => false,
            'message' => 'These credentials do not match our records.',
            'errors' => ['email' => ['These credentials do not match our records.']],
        ], 422);
    }

    /**
     * Email a password-reset link, delegating to whichever module recognizes
     * the email — same module-detection loop as login(), no token issued.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate(['email' => 'required|email|max:255']);
        $email = $validated['email'];

        foreach ($this->registry->modules() as $moduleKey => $descriptor) {
            if (! $this->registry->emailBelongsToModule($moduleKey, $email)) {
                continue;
            }

            if (empty($descriptor['ready'])) {
                break;
            }

            $controllerClass = $descriptor['api_auth_controller'] ?? null;

            if (! $controllerClass || ! class_exists($controllerClass)) {
                break;
            }

            return app($controllerClass)->forgotPassword($request);
        }

        // Same response whether or not the email matched, to avoid account enumeration
        // (mirrors each module's own forgotPassword() behavior).
        return response()->json([
            'success' => true,
            'message' => 'If that email is registered for a store account, we sent a reset link.',
        ]);
    }
}
