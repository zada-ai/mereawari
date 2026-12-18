<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\Models\MereswariConnection;
use App\Models\MereswariOrderReceipt;
use App\Services\MereswariSyncService;
use Illuminate\Http\Request;

class MereswariSyncController extends Controller
{
    public function __construct(
        protected MereswariSyncService $sync
    ) {}

    public function index(Request $request)
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $locations = BusinessLocation::where('business_id', $businessId)->pluck('name', 'id');

        $connection = MereswariConnection::query()
            ->where('business_id', $businessId)
            ->latest('id')
            ->first();

        $orders = MereswariOrderReceipt::query()
            ->where('business_id', $businessId)
            ->latest('id')
            ->limit(25)
            ->get();

        $incomingWebhookUrl = rtrim((string) config('app.url'), '/').'/api/mereswari/orders';

        return view('mereswari.index', compact('locations', 'connection', 'orders', 'incomingWebhookUrl'));
    }

    public function save(Request $request)
    {
        $businessId = (int) $request->session()->get('user.business_id');

        $data = $request->validate([
            'api_base_url' => ['required', 'url', 'max:500'],
            'location_id' => ['nullable', 'integer'],
            'api_key' => ['required', 'string', 'max:150'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable'],
            'auto_sync_enabled' => ['nullable'],
        ]);

        $connection = MereswariConnection::query()
            ->where('business_id', $businessId)
            ->latest('id')
            ->first();

        if (! $connection && empty($data['webhook_secret'])) {
            return redirect()->back()->with('status', [
                'success' => 0,
                'msg' => 'Webhook Secret is required when creating a new connection.',
            ]);
        }

        $attrs = [
            'business_id' => $businessId,
            'location_id' => ! empty($data['location_id']) ? (int) $data['location_id'] : null,
            'api_base_url' => rtrim(trim($data['api_base_url']), '/'),
            'api_key' => trim($data['api_key']),
            'is_active' => $request->boolean('is_active', true),
            'auto_sync_enabled' => $request->boolean('auto_sync_enabled', true),
        ];

        if (! empty($data['webhook_secret'])) {
            $attrs['webhook_secret'] = trim($data['webhook_secret']);
        }

        if ($connection) {
            $connection->update($attrs);
        } else {
            MereswariConnection::query()->create($attrs);
        }

        return redirect()->route('mereswari.index')->with('status', [
            'success' => 1,
            'msg' => 'MereSwari connection settings saved successfully.',
        ]);
    }

    public function test(Request $request)
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $connection = MereswariConnection::query()->where('business_id', $businessId)->latest('id')->first();

        if (! $connection) {
            return redirect()->route('mereswari.index')->with('status', [
                'success' => 0,
                'msg' => 'Please save MereSwari connection credentials first.',
            ]);
        }

        $res = $this->sync->ping($connection);
        $ok = ! empty($res['success']);
        $storeName = data_get($res, 'connection.store_name', 'Connected Store');
        $vertical = data_get($res, 'connection.vertical', '');

        $connection->update([
            'last_status' => $ok ? "Connected to {$storeName} ({$vertical})" : ('Ping failed: '.($res['message'] ?? 'Unknown error')),
        ]);

        return redirect()->route('mereswari.index')->with('status', [
            'success' => $ok ? 1 : 0,
            'msg' => $ok
                ? "Connected to MereSwari Store: {$storeName} ({$vertical})."
                : ('Connection failed: '.($res['message'] ?? 'Check API Key & Secret')),
        ]);
    }

    public function syncNow(Request $request)
    {
        @set_time_limit(300);

        $businessId = (int) $request->session()->get('user.business_id');
        $connection = MereswariConnection::query()->where('business_id', $businessId)->latest('id')->first();

        if (! $connection || ! $connection->is_active) {
            return redirect()->route('mereswari.index')->with('status', [
                'success' => 0,
                'msg' => 'No active MereSwari connection found.',
            ]);
        }

        $result = $this->sync->syncAllProducts($connection);
        $catOk = (int) data_get($result, 'categories.processed', 0);
        $prodOk = (int) data_get($result, 'products.processed', 0);
        $prodFail = (int) data_get($result, 'products.failed', 0);

        return redirect()->route('mereswari.index')->with('status', [
            'success' => $prodFail === 0 ? 1 : 0,
            'msg' => "Sync finished: {$catOk} categories synced, {$prodOk} products synced ({$prodFail} failed).",
        ]);
    }
}
