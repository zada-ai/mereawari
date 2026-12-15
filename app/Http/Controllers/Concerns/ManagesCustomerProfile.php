<?php

namespace App\Http\Controllers\Concerns;

use App\Base\Services\ImageUploader\ImageUploaderContract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @group Storefront-Concerns
 *
 * Shared customer profile show/update logic for storefront modules (Food, Grocery, ...) —
 * identical across modules since the customer account is one shared User table. Each
 * controller using this trait must define profilePageComponent(), profileRouteName(),
 * and loginRouteName().
 */
trait ManagesCustomerProfile
{
    abstract protected function profilePageComponent(): string;

    abstract protected function profileRouteName(): string;

    abstract protected function loginRouteName(): string;

    /**
     * Render the customer profile page (redirects to login if guest).
     */
    public function show(): Response|RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->route($this->loginRouteName());
        }

        return Inertia::render($this->profilePageComponent(), array_merge($this->customerPageProps(), [
            'user' => $this->serializeCustomerUser(auth()->user()),
            'successMessage' => session('successMessage'),
        ]));
    }

    /**
     * Update customer name, password, and/or profile picture.
     */
    public function update(Request $request, ImageUploaderContract $imageUploader): RedirectResponse|JsonResponse
    {
        if (! Auth::check()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->route($this->loginRouteName());
        }

        $validated = $request->validate([
            'name' => ['required_without:password', 'nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'min:6', 'max:255'],
            'profile_picture' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:2048'],
        ]);

        $user = Auth::user();

        $payload = [];

        if (! empty($validated['name'])) {
            $payload['name'] = $validated['name'];
        }

        if (! empty($validated['password'])) {
            $payload['password'] = Hash::make($validated['password']);
        }

        if ($uploadedFile = $request->file('profile_picture')) {
            $payload['profile_picture'] = $imageUploader->file($uploadedFile)
                ->saveProfilePicture();
        }

        if ($payload === [] && empty($validated['password']) && ! $request->hasFile('profile_picture')) {
            return redirect()
                ->route($this->profileRouteName())
                ->with('error', 'Nothing to update.');
        }

        if ($payload !== []) {
            $user->update($payload);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'message' => 'Profile updated successfully.',
                'user' => $this->serializeCustomerUser($user->fresh()),
            ]);
        }

        return redirect()
            ->route($this->profileRouteName())
            ->with('successMessage', 'Profile updated successfully.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeCustomerUser($user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'gender' => $user->gender,
            'profile_picture' => $user->profile_picture,
        ];
    }
}
