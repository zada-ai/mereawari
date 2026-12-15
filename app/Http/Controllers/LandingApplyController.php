<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SharesLandingFooter;
use App\Http\Controllers\Web\BaseController;
use App\Mail\Mailer\LandingApplicationEmail;
use App\Models\Admin\LandingApplication;
use App\Models\Admin\LandingPage;
use App\Models\Admin\SingleLandingHeader;
use App\Models\Languages;
use App\Services\Landing\LandingModuleCatalog;
use App\Services\Landing\LandingSectionCatalog;
use App\Services\Landing\LandingSeo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Public application forms for sellers (/apply/vendor) and delivery partners (/apply/rider).
 * Submissions go to the admin Applications inbox and the admin is told by email.
 */
class LandingApplyController extends BaseController
{
    use SharesLandingFooter;

    public function show(Request $request, string $type)
    {
        $this->assertType($type);

        $defaultLocale = Languages::where('default_status', true)->value('code') ?? 'en';
        $selectedLocale = $request->input('locale', session('selectedLocale', $defaultLocale));
        session(['selectedLocale' => $selectedLocale]);

        $sections = app(LandingSectionCatalog::class)->forLocale($selectedLocale);

        $header = SingleLandingHeader::whereIn('locale', [$selectedLocale, $defaultLocale, 'en'])
            ->orderByRaw('FIELD(locale, ?, ?, ?)', [$selectedLocale, $defaultLocale, 'en'])
            ->first();

        app(LandingSeo::class)->share([
            'path' => '/apply/' . $type,
            'title' => $sections['apply_' . $type]['title'] ?? null,
            'description' => $sections['apply_' . $type]['subtitle'] ?? null,
        ], $selectedLocale);

        return Inertia::render('pages/landingpage/apply', [
            'type' => $type,
            'page' => $sections['apply_' . $type] ?? null,
            'form' => $sections['apply_form'] ?? null,
            'modules' => $type === 'vendor' ? $this->sellerModules($selectedLocale) : [],
            'singlelandingHeader' => $header,
            'legalLinks' => LandingPage::footerLinks($selectedLocale),
            'footerContact' => $this->footerContact($selectedLocale),
            'locales' => Languages::where('active', true)->pluck('name', 'code'),
            'defaultLocale' => $defaultLocale,
            'selectedLocale' => $selectedLocale,
        ]);
    }

    public function store(Request $request, string $type)
    {
        $this->assertType($type);

        // Hidden field that only bots fill in: pretend it worked.
        if ($request->filled('website')) {
            return response()->json(['status' => 'ok']);
        }

        $modules = array_column($this->sellerModules(null), 'key');

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+()\-\s]{6,30}$/'],
            'email' => 'nullable|email|max:190',
            'city' => 'nullable|string|max:150',
            'business' => 'nullable|string|max:150',
            'module' => ['nullable', 'string', Rule::in($modules)],
            'message' => 'nullable|string|max:2000',
        ]);

        // The same person pressing send twice does not create two rows.
        $existing = LandingApplication::where('type', $type)
            ->where('phone', $data['phone'])
            ->where('created_at', '>=', now()->subDay())
            ->exists();

        if ($existing) {
            return response()->json(['status' => 'ok']);
        }

        $application = LandingApplication::create(array_merge($data, [
            'type' => $type,
            // Only sellers pick a module.
            'module' => $type === 'vendor' ? ($data['module'] ?? null) : null,
            'status' => 'new',
            'locale' => session('selectedLocale'),
            'ip' => $request->ip(),
        ]));

        // A mail problem must never lose the application: it is already saved.
        try {
            if ($to = env('MAIL_FROM_ADDRESS')) {
                Mail::to($to)->send(new LandingApplicationEmail($application));
            }
        } catch (\Throwable $e) {
            Log::warning('Landing application email failed: ' . $e->getMessage());
        }

        return response()->json(['status' => 'ok']);
    }

    private function assertType(string $type): void
    {
        abort_unless(in_array($type, LandingApplication::TYPES, true), 404);
    }

    /**
     * Modules a seller can apply to: the ones with a store portal that are installed and on.
     *
     * @return array<int, array{key: string, name: string}>
     */
    private function sellerModules(?string $locale): array
    {
        $available = collect(app(LandingModuleCatalog::class)->forLocale($locale))->keyBy('key');

        return collect(config('admin_modules', []))
            ->filter(fn ($module, $key) => isset($module['store_portal']) && $available->has($key))
            ->map(fn ($module, $key) => ['key' => $key, 'name' => $available[$key]['name']])
            ->values()
            ->all();
    }
}
