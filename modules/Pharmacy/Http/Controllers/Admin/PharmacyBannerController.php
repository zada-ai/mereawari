<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Models\PharmacyBanner;
use Modules\Pharmacy\Models\PharmacyCategory;
use Modules\Pharmacy\Models\PharmacyPromoCode;
use Modules\Pharmacy\Models\PharmacyStore;

/**
 * @group Pharmacy-Admin-Banners
 *
 * CRUD and status management for pharmacy promotional banners.
 */
class PharmacyBannerController extends Controller
{
    // Link type options exposed to the frontend.
    private const LINK_TYPES = [
        ['value' => 'none',       'label' => 'None (display only)'],
        ['value' => 'store',      'label' => 'Store'],
        ['value' => 'category',   'label' => 'Category'],
        ['value' => 'promo_code', 'label' => 'Promo / Coupon Code'],
    ];

    /**
     * Render the banners list Inertia page.
     */
    public function index(): Response
    {
        return Inertia::render('pharmacy-delivery/admin/banners/index', [
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * Render the create banner Inertia form page with link target options.
     */
    public function create(): Response
    {
        return Inertia::render('pharmacy-delivery/admin/banners/create', [
            'link_types'  => self::LINK_TYPES,
            'stores'      => $this->storeOptions(),
            'categories'  => $this->categoryOptions(),
            'promo_codes' => $this->promoCodeOptions(),
        ]);
    }

    /**
     * Render the edit banner Inertia form page with link target options.
     */
    public function edit(int $id): Response
    {
        $banner = PharmacyBanner::findOrFail($id);

        return Inertia::render('pharmacy-delivery/admin/banners/create', [
            'banner'      => $banner,
            'link_types'  => self::LINK_TYPES,
            'stores'      => $this->storeOptions(),
            'categories'  => $this->categoryOptions(),
            'promo_codes' => $this->promoCodeOptions(),
        ]);
    }

    /**
     * Return a filtered, paginated JSON list of banners for the admin table.
     */
    public function list(Request $request): JsonResponse
    {
        $query = PharmacyBanner::query()->orderBy('sort_order')->orderByDesc('created_at');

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
            'link_type'   => 'required|in:none,store,category,promo_code',
            'link_target' => 'nullable|string|max:500',
            'sort_order'  => 'nullable|integer|min:0',
            'active'      => 'nullable|boolean',
            'starts_at'   => 'nullable|date',
            'ends_at'     => 'nullable|date|after_or_equal:starts_at',
            'image'       => 'nullable|image|max:4096',
        ]);

        $banner = PharmacyBanner::create([
            'title'       => $validated['title'],
            'link_type'   => $validated['link_type'],
            'link_target' => $validated['link_target'] ?? null,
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

        $banner = PharmacyBanner::findOrFail($id);

        $validated = $request->validate([
            'title'        => 'required|string|max:255',
            'link_type'    => 'required|in:none,store,category,promo_code',
            'link_target'  => 'nullable|string|max:500',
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

        $banner = PharmacyBanner::findOrFail($id);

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
            'id'     => 'required|integer|exists:pharmacy_banners,id',
            'status' => 'required|boolean',
        ]);

        PharmacyBanner::where('id', $validated['id'])->update(['active' => $validated['status']]);

        return response()->json(['successMessage' => 'Banner status updated successfully.']);
    }

    // ─── helpers ───────────────────────────────────────────────────────────────

    /**
     * Active stores for banner link-target select options.
     */
    private function storeOptions(): array
    {
        return PharmacyStore::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->toArray();
    }

    /**
     * Active categories for banner link-target select options, labeled with their store
     * for disambiguation since categories (unlike Food's global cuisines) are per-store.
     */
    private function categoryOptions(): array
    {
        return PharmacyCategory::query()
            ->where('active', true)
            ->with('store:id,name')
            ->orderBy('sort_order')
            ->get(['id', 'name', 'pharmacy_store_id'])
            ->map(fn (PharmacyCategory $category) => [
                'id'   => $category->id,
                'name' => $category->name.' ('.($category->store->name ?? 'Unknown').')',
            ])
            ->toArray();
    }

    /**
     * Active promo codes for banner link-target select options.
     */
    private function promoCodeOptions(): array
    {
        return PharmacyPromoCode::active()
            ->orderBy('code')
            ->get(['id', 'code', 'type', 'value'])
            ->map(fn (PharmacyPromoCode $promo) => [
                'id'    => $promo->id,
                'code'  => $promo->code,
                'label' => $promo->code.' ('
                    .($promo->type === 'percentage' ? $promo->value.'% off' : 'flat '.$promo->value.')'),
            ])
            ->toArray();
    }

    /**
     * Store an uploaded banner image and return its filename.
     */
    private function storeImage($file): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs('uploads/pharmacy/banners', $filename, 'local');

        return $filename;
    }

    /**
     * Delete a banner image file from local storage.
     */
    private function deleteImage(string $filename): void
    {
        Storage::disk('local')->delete('uploads/pharmacy/banners/'.$filename);
    }
}
