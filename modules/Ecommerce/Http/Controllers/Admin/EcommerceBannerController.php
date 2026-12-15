<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Models\EcommerceBanner;
use Modules\Ecommerce\Models\EcommerceStore;

/**
 * @group Ecommerce-Admin-Banners
 *
 * CRUD and status management for ecommerce promotional banners.
 */
class EcommerceBannerController extends Controller
{
    // Link type options exposed to the frontend.
    private const LINK_TYPES = [
        ['value' => 'none',       'label' => 'None (display only)'],
        ['value' => 'store',      'label' => 'Store'],
        ['value' => 'category',   'label' => 'Category'],
    ];

    // Where on the customer app's marketplace home a banner is shown.
    private const PLACEMENTS = [
        ['value' => 'hero',  'label' => 'Hero carousel (top of home)'],
        ['value' => 'promo', 'label' => 'Promo strip (lower on home)'],
    ];

    /**
     * Render the banners list Inertia page.
     */
    public function index(): Response
    {
        return Inertia::render('ecommerce/admin/banners/index', [
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the create banner Inertia form page with link target options.
     */
    public function create(): Response
    {
        return Inertia::render('ecommerce/admin/banners/create', [
            'link_types'  => self::LINK_TYPES,
            'placements'  => self::PLACEMENTS,
            'stores'      => $this->storeOptions(),
            'categories'  => $this->categoryOptions(),
        ]);
    }

    /**
     * Render the edit banner Inertia form page with link target options.
     */
    public function edit(int $id): Response
    {
        $banner = EcommerceBanner::findOrFail($id);

        return Inertia::render('ecommerce/admin/banners/create', [
            'banner'      => $banner,
            'link_types'  => self::LINK_TYPES,
            'placements'  => self::PLACEMENTS,
            'stores'      => $this->storeOptions(),
            'categories'  => $this->categoryOptions(),
        ]);
    }

    /**
     * Return a filtered, paginated JSON list of banners for the admin table.
     */
    public function list(Request $request): JsonResponse
    {
        $query = EcommerceBanner::query()->orderBy('sort_order')->orderByDesc('created_at');

        if ($search = trim((string) $request->input('search'))) {
            $query->where('title', 'like', '%'.$search.'%');
        }

        if ($request->filled('status')) {
            $query->where('active', (int) $request->input('status') === 1);
        }

        $perPage = (int) $request->input('limit', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;

        $results = $query->paginate($perPage);

        return response()->json([
            'results'   => $results->items(),
            'paginator' => $results,
        ]);
    }

    /**
     * Create a new banner and optionally store its image.
     */
    public function store(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'title'       => 'required|string|max:255',
            'link_type'   => 'required|in:none,store,category',
            'link_target' => 'nullable|string|max:500',
            'placement'   => 'nullable|in:hero,promo',
            'sort_order'  => 'nullable|integer|min:0',
            'active'      => 'nullable|boolean',
            'starts_at'   => 'nullable|date',
            'ends_at'     => 'nullable|date|after_or_equal:starts_at',
            'image'       => 'nullable|image|max:4096',
        ]);

        $banner = EcommerceBanner::create([
            'title'       => $validated['title'],
            'link_type'   => $validated['link_type'],
            'link_target' => $validated['link_target'] ?? null,
            'placement'   => $validated['placement'] ?? 'hero',
            'sort_order'  => $validated['sort_order'] ?? 0,
            'active'      => $request->boolean('active', true),
            'starts_at'   => $validated['starts_at'] ?? null,
            'ends_at'     => $validated['ends_at'] ?? null,
        ]);

        if ($request->hasFile('image')) {
            $banner->image = $this->storeImage($request->file('image'));
            $banner->save();
        }

        return response()->json([
            'successMessage' => 'Banner created successfully.',
            'banner'         => $banner,
        ], 201);
    }

    /**
     * Update an existing banner fields and image.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $banner = EcommerceBanner::findOrFail($id);

        $validated = $request->validate([
            'title'        => 'required|string|max:255',
            'link_type'    => 'required|in:none,store,category',
            'link_target'  => 'nullable|string|max:500',
            'placement'    => 'nullable|in:hero,promo',
            'sort_order'   => 'nullable|integer|min:0',
            'active'       => 'nullable|boolean',
            'starts_at'    => 'nullable|date',
            'ends_at'      => 'nullable|date|after_or_equal:starts_at',
            'image'        => 'nullable|image|max:4096',
            'remove_image' => 'nullable|boolean',
        ]);

        $banner->title       = $validated['title'];
        $banner->link_type   = $validated['link_type'];
        $banner->link_target = $validated['link_target'] ?? null;
        $banner->placement   = $validated['placement'] ?? $banner->placement ?? 'hero';
        $banner->sort_order  = $validated['sort_order'] ?? $banner->sort_order;
        $banner->active      = $request->boolean('active', $banner->active);
        $banner->starts_at   = $validated['starts_at'] ?? null;
        $banner->ends_at     = $validated['ends_at'] ?? null;

        if ($request->boolean('remove_image') && $banner->image) {
            $this->deleteImage($banner->image);
            $banner->image = null;
        }

        if ($request->hasFile('image')) {
            if ($banner->image) {
                $this->deleteImage($banner->image);
            }
            $banner->image = $this->storeImage($request->file('image'));
        }

        $banner->save();

        return response()->json([
            'successMessage' => 'Banner updated successfully.',
            'banner'         => $banner,
        ], 201);
    }

    /**
     * Delete a banner and its stored image file.
     */
    public function destroy(int $id): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $banner = EcommerceBanner::findOrFail($id);

        if ($banner->image) {
            $this->deleteImage($banner->image);
        }

        $banner->delete();

        return response()->json(['successMessage' => 'Banner deleted successfully.']);
    }

    /**
     * Toggle active status for a banner.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        if (env('APP_FOR') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $validated = $request->validate([
            'id'     => 'required|integer|exists:ecommerce_banners,id',
            'status' => 'required|boolean',
        ]);

        EcommerceBanner::where('id', $validated['id'])->update(['active' => $validated['status']]);

        return response()->json(['successMessage' => 'Banner status updated successfully.']);
    }

    // ─── helpers ───────────────────────────────────────────────────────────────

    /**
     * Active stores for banner link-target select options.
     */
    private function storeOptions(): array
    {
        return EcommerceStore::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->toArray();
    }

    /**
     * Active marketplace categories for banner link-target select options (depth-ordered labels).
     */
    private function categoryOptions(): array
    {
        return array_map(
            fn (array $c) => ['id' => $c['id'], 'name' => $c['label']],
            app(\Modules\Ecommerce\Services\EcommerceProductService::class)->categoryOptions()
        );
    }

    /** Persist an uploaded tag image and return its filename. */
    private function storeImage($file): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/ecommerce/banners/', $filename, 'local');

        return $filename;
    }

    /** Remove a previously stored tag image file. */
    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/ecommerce/banners/'.$filename);
    }
}
