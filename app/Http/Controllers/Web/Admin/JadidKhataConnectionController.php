<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Integration\JadidKhataConnection;
use App\Models\Integration\JadidKhataIdMap;
use App\Models\Integration\JadidKhataSyncLog;
use App\Services\Integration\JadidKhataSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\Grocery\Models\GroceryStore;
use Modules\Pharmacy\Models\PharmacyStore;

class JadidKhataConnectionController extends Controller
{
    public function __construct(
        protected JadidKhataSyncService $sync
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $isAdmin = $this->isAdminUser($user);
        $storesByVertical = $this->accessibleStoresByVertical($user, $isAdmin);

        if (! $isAdmin && $this->countStores($storesByVertical) === 0) {
            abort(403, 'You do not have permission to manage Jadid Khata connections.');
        }

        $connQuery = JadidKhataConnection::query()->latest('id');
        if (! $isAdmin) {
            $connQuery->where(function ($q) use ($storesByVertical) {
                foreach ($storesByVertical as $vertical => $stores) {
                    $ids = $stores->pluck('id')->all();
                    if ($ids !== []) {
                        $q->orWhere(function ($sub) use ($vertical, $ids) {
                            $sub->where('vertical', $vertical)->whereIn('store_id', $ids);
                        });
                    }
                }
            });
        }

        $connModels = $connQuery->get();
        $allowedConnIds = $connModels->pluck('id')->all();

        $connections = $connModels->map(function (JadidKhataConnection $conn) {
            $store = $this->sync->resolveStore($conn->vertical, (int) $conn->store_id);
            $catCount = JadidKhataIdMap::query()
                ->where('connection_id', $conn->id)
                ->where('entity_type', 'category')
                ->count();
            $prodCount = JadidKhataIdMap::query()
                ->where('connection_id', $conn->id)
                ->where('entity_type', 'product')
                ->count();

            return [
                'id' => $conn->id,
                'name' => $conn->name,
                'vertical' => $conn->vertical,
                'vertical_label' => JadidKhataConnection::VERTICALS[$conn->vertical] ?? $conn->vertical,
                'store_id' => $conn->store_id,
                'store_name' => $store['name'] ?? ('Store #'.$conn->store_id),
                'jk_business_id' => $conn->jk_business_id,
                'jk_location_id' => $conn->jk_location_id,
                'jk_webhook_url' => $conn->jk_webhook_url,
                'api_key_masked' => substr($conn->api_key, 0, 12).'...'.substr($conn->api_key, -4),
                'is_active' => (bool) $conn->is_active,
                'auto_create_categories' => (bool) $conn->auto_create_categories,
                'mapped_categories' => $catCount,
                'mapped_products' => $prodCount,
                'last_synced_at' => $conn->last_synced_at?->toDateTimeString(),
            ];
        });

        $logsQuery = JadidKhataSyncLog::query()
            ->with('connection:id,name,vertical')
            ->latest('id')
            ->limit(30);

        if (! $isAdmin) {
            $logsQuery->whereIn('connection_id', $allowedConnIds ?: [0]);
        }

        $logs = $logsQuery->get()->map(fn (JadidKhataSyncLog $log) => [
            'id' => $log->id,
            'connection_name' => $log->connection?->name ?? '—',
            'vertical' => $log->connection?->vertical ?? '—',
            'direction' => $log->direction,
            'action' => $log->action,
            'status' => $log->status,
            'processed_count' => $log->processed_count,
            'failed_count' => $log->failed_count,
            'summary' => $log->summary,
            'created_at' => $log->created_at?->toDateTimeString(),
        ]);

        // For Store Owners, filter verticals dropdown to only verticals where they own a store
        $availableVerticals = JadidKhataConnection::VERTICALS;
        $defaultVertical = 'grocery';
        $defaultStoreId = '';
        $backUrl = null;

        if (! $isAdmin) {
            $availableVerticals = array_filter(
                JadidKhataConnection::VERTICALS,
                fn ($label, $key) => $storesByVertical[$key]->isNotEmpty(),
                ARRAY_FILTER_USE_BOTH
            );
            $defaultVertical = (string) (array_key_first($availableVerticals) ?: 'grocery');
            $firstStore = $storesByVertical[$defaultVertical]->first();
            $defaultStoreId = $firstStore ? (int) $firstStore->id : '';
            $backUrl = match ($defaultVertical) {
                'food_delivery' => '/food-delivery/store/dashboard',
                'grocery' => '/grocery-delivery/store/dashboard',
                'pharmacy' => '/pharmacy-delivery/store/dashboard',
                'ecommerce' => '/ecommerce/store/dashboard',
                default => null,
            };
        }

        return Inertia::render('pages/jadid_khata/index', [
            'connections' => $connections,
            'logs' => $logs,
            'stores_by_vertical' => $storesByVertical,
            'verticals' => $availableVerticals,
            'default_vertical' => $defaultVertical,
            'default_store_id' => $defaultStoreId,
            'is_admin' => $isAdmin,
            'back_url' => $backUrl,
            'api_base_url' => rtrim((string) config('app.url'), '/').'/api/v1/integrations/jadid-khata',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'vertical' => ['required', Rule::in(array_keys(JadidKhataConnection::VERTICALS))],
            'store_id' => ['required', 'integer', 'min:1'],
            'jk_business_id' => ['nullable', 'string', 'max:64'],
            'jk_location_id' => ['nullable', 'string', 'max:64'],
            'jk_webhook_url' => ['nullable', 'url', 'max:500'],
            'auto_create_categories' => ['nullable', 'boolean'],
        ]);

        $this->assertCanManageStore($request->user(), $data['vertical'], (int) $data['store_id']);

        if (! $this->sync->resolveStore($data['vertical'], (int) $data['store_id'])) {
            return response()->json([
                'message' => 'Selected store does not exist for this vertical.',
            ], 422);
        }

        $exists = JadidKhataConnection::query()
            ->where('vertical', $data['vertical'])
            ->where('store_id', (int) $data['store_id'])
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'A Jadid Khata connection already exists for this store.',
            ], 422);
        }

        $plainApiKey = 'jk_live_'.Str::random(40);
        $plainSecret = 'whsec_'.Str::random(48);

        $conn = JadidKhataConnection::query()->create([
            'name' => trim($data['name']),
            'vertical' => $data['vertical'],
            'store_id' => (int) $data['store_id'],
            'jk_business_id' => $data['jk_business_id'] ?? null,
            'jk_location_id' => $data['jk_location_id'] ?? null,
            'jk_webhook_url' => $data['jk_webhook_url'] ?? null,
            'api_key' => $plainApiKey,
            'webhook_secret' => $plainSecret,
            'is_active' => true,
            'auto_create_categories' => array_key_exists('auto_create_categories', $data) ? (bool) $data['auto_create_categories'] : true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Connection created. Copy the API Key and Webhook Secret now — the secret will not be shown again.',
            'connection_id' => $conn->id,
            'credentials' => [
                'api_key' => $plainApiKey,
                'webhook_secret' => $plainSecret,
            ],
        ], 201);
    }

    public function update(Request $request, JadidKhataConnection $connection): JsonResponse
    {
        $this->assertCanManageStore($request->user(), $connection->vertical, (int) $connection->store_id);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'jk_business_id' => ['nullable', 'string', 'max:64'],
            'jk_location_id' => ['nullable', 'string', 'max:64'],
            'jk_webhook_url' => ['nullable', 'url', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'auto_create_categories' => ['sometimes', 'boolean'],
        ]);

        $connection->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Connection updated.',
        ]);
    }

    public function rotateSecret(Request $request, JadidKhataConnection $connection): JsonResponse
    {
        $this->assertCanManageStore($request->user(), $connection->vertical, (int) $connection->store_id);

        $plainApiKey = 'jk_live_'.Str::random(40);
        $plainSecret = 'whsec_'.Str::random(48);

        $connection->update([
            'api_key' => $plainApiKey,
            'webhook_secret' => $plainSecret,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Credentials rotated. Update Jadid Khata POS with these new keys.',
            'credentials' => [
                'api_key' => $plainApiKey,
                'webhook_secret' => $plainSecret,
            ],
        ]);
    }

    public function destroy(Request $request, JadidKhataConnection $connection): JsonResponse
    {
        $this->assertCanManageStore($request->user(), $connection->vertical, (int) $connection->store_id);

        $connection->delete();

        return response()->json([
            'success' => true,
            'message' => 'Connection deleted.',
        ]);
    }

    protected function isAdminUser($user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->hasRole('super-admin')
            || $user->hasRole('admin')
            || $user->can('general-settings-view');
    }

    /**
     * @return array<string, \Illuminate\Support\Collection<int, object>>
     */
    protected function accessibleStoresByVertical($user, bool $isAdmin): array
    {
        if ($isAdmin) {
            return [
                'food_delivery' => FoodStore::query()->orderBy('name')->get(['id', 'name']),
                'grocery' => GroceryStore::query()->orderBy('name')->get(['id', 'name']),
                'pharmacy' => PharmacyStore::query()->orderBy('name')->get(['id', 'name']),
                'ecommerce' => EcommerceStore::query()->orderBy('name')->get(['id', 'name']),
            ];
        }

        $uid = (int) $user->id;

        return [
            'food_delivery' => FoodStore::query()->where('user_id', $uid)->orderBy('name')->get(['id', 'name']),
            'grocery' => GroceryStore::query()->where('user_id', $uid)->orderBy('name')->get(['id', 'name']),
            'pharmacy' => PharmacyStore::query()->where('user_id', $uid)->orderBy('name')->get(['id', 'name']),
            'ecommerce' => EcommerceStore::query()->where('user_id', $uid)->orderBy('name')->get(['id', 'name']),
        ];
    }

    protected function countStores(array $storesByVertical): int
    {
        $total = 0;
        foreach ($storesByVertical as $list) {
            $total += $list->count();
        }

        return $total;
    }

    protected function assertCanManageStore($user, string $vertical, int $storeId): void
    {
        if ($this->isAdminUser($user)) {
            return;
        }

        $uid = (int) $user->id;
        $owns = match ($vertical) {
            'food_delivery' => FoodStore::query()->where('id', $storeId)->where('user_id', $uid)->exists(),
            'grocery' => GroceryStore::query()->where('id', $storeId)->where('user_id', $uid)->exists(),
            'pharmacy' => PharmacyStore::query()->where('id', $storeId)->where('user_id', $uid)->exists(),
            'ecommerce' => EcommerceStore::query()->where('id', $storeId)->where('user_id', $uid)->exists(),
            default => false,
        };

        if (! $owns) {
            abort(403, 'You can only manage Jadid Khata integration for your own stores.');
        }
    }
}
