<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesLandingCms;
use App\Http\Controllers\Web\BaseController;
use App\Models\Admin\LandingPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Admin CMS for the legal pages (privacy, terms, compliance) shown from the landing footer.
 * The slugs are fixed; admins edit the per-language title and body.
 */
class LandingPageController extends BaseController
{
    use ManagesLandingCms;

    public function index()
    {
        return Inertia::render('pages/landing-cms/pages/index');
    }

    public function list()
    {
        $defaultLocale = $this->cmsDefaultLocale();

        $pages = LandingPage::with('translations')->orderBy('id')->get()->map(function (LandingPage $page) use ($defaultLocale) {
            $translation = $page->translations->firstWhere('locale', $defaultLocale)
                ?? $page->translations->firstWhere('locale', 'en')
                ?? $page->translations->first();

            return [
                'id' => $page->id,
                'slug' => $page->slug,
                'title' => $translation?->title ?? $page->slug,
                'is_active' => $page->is_active,
                'translated_locales' => $page->translations->pluck('locale')->values(),
            ];
        });

        return response()->json(['results' => $pages]);
    }

    public function edit($id)
    {
        $page = LandingPage::with('translations')->findOrFail($id);

        return Inertia::render('pages/landing-cms/pages/edit', [
            'page' => ['id' => $page->id, 'slug' => $page->slug, 'is_active' => $page->is_active],
            'translations' => $page->translations->keyBy('locale')->map(fn ($t) => [
                'title' => $t->title,
                'body' => $t->body,
            ]),
            'languages' => $this->cmsLanguages(),
            'defaultLocale' => $this->cmsDefaultLocale(),
            'aiEnabled' => $this->cmsAiEnabled(),
            'app_for' => env('APP_FOR'),
        ]);
    }

    public function update(Request $request, $id)
    {
        $page = LandingPage::findOrFail($id);
        $locales = $this->cmsLocaleCodes();
        $defaultLocale = $this->cmsDefaultLocale();

        $data = $request->validate([
            'is_active' => 'required|boolean',
            'translations' => 'required|array',
            'translations.*.title' => 'nullable|string|max:255',
            'translations.*.body' => 'nullable|string',
        ]);

        if (blank($data['translations'][$defaultLocale]['title'] ?? null)) {
            return back()->withErrors(["translations.$defaultLocale.title" => 'The default language title is required.']);
        }

        DB::transaction(function () use ($page, $data, $locales) {
            $page->update(['is_active' => $data['is_active']]);

            foreach ($data['translations'] as $locale => $fields) {
                $locale = strtolower($locale);

                if (! in_array($locale, $locales, true)) {
                    continue;
                }

                if (blank($fields['title'] ?? null)) {
                    $page->translations()->where('locale', $locale)->delete();

                    continue;
                }

                $page->translations()->updateOrCreate(['locale' => $locale], [
                    'title' => $fields['title'],
                    'body' => $fields['body'] ?? '',
                ]);
            }
        });

        return back()->with('successMessage', 'Page updated successfully.');
    }
}
