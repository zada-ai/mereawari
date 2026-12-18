@extends('layouts.app')
@section('title', 'MereSwari Integration')

@section('content')
<section class="content-header">
    <h1>MereSwari Store Sync <small>Categories, Products &amp; Stock Sync</small></h1>
</section>

<section class="content">
    <div class="row">
        <div class="col-md-6">
            <div class="box box-primary">
                <div class="box-header with-border">
                    <h3 class="box-title">Connection Settings</h3>
                </div>
                <form method="POST" action="{{ route('mereswari.save') }}">
                    @csrf
                    <div class="box-body">
                        <div class="form-group">
                            <label>MereSwari Sync API Base URL <span class="text-danger">*</span></label>
                            <input type="url" name="api_base_url" class="form-control" required
                                value="{{ old('api_base_url', $connection->api_base_url ?? 'https://business.mereswari.com/api/v1/integrations/jadid-khata') }}">
                        </div>

                        <div class="form-group">
                            <label>POS Branch / Location (Optional — leave blank for all locations)</label>
                            <select name="location_id" class="form-control">
                                <option value="">All Business Locations</option>
                                @foreach($locations as $locId => $locName)
                                    <option value="{{ $locId }}" {{ (old('location_id', $connection->location_id ?? '') == $locId) ? 'selected' : '' }}>
                                        {{ $locName }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group">
                            <label>API Key (<code>X-JK-Api-Key</code>) <span class="text-danger">*</span></label>
                            <input type="text" name="api_key" class="form-control" required
                                placeholder="jk_live_..."
                                value="{{ old('api_key', $connection->api_key ?? '') }}">
                        </div>

                        <div class="form-group">
                            <label>Webhook Secret (HMAC-SHA256) @if(!$connection)<span class="text-danger">*</span>@endif</label>
                            <input type="password" name="webhook_secret" class="form-control" autocomplete="new-password"
                                placeholder="{{ $connection ? '•••••••• (saved — leave blank to keep existing)' : 'whsec_...' }}">
                        </div>

                        <div class="checkbox">
                            <label>
                                <input type="checkbox" name="is_active" value="1" {{ old('is_active', $connection->is_active ?? true) ? 'checked' : '' }}>
                                Connection Active
                            </label>
                        </div>
                        <div class="checkbox">
                            <label>
                                <input type="checkbox" name="auto_sync_enabled" value="1" {{ old('auto_sync_enabled', $connection->auto_sync_enabled ?? true) ? 'checked' : '' }}>
                                Auto-sync Categories, Products &amp; Stock changes to MereSwari in real time
                            </label>
                        </div>
                    </div>
                    <div class="box-footer">
                        <button type="submit" class="btn btn-primary">Save Settings</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-md-6">
            <div class="box box-success">
                <div class="box-header with-border">
                    <h3 class="box-title">Sync Actions &amp; Status</h3>
                </div>
                <div class="box-body">
                    <p><strong>Last Synced:</strong> {{ $connection && $connection->last_synced_at ? $connection->last_synced_at->toDateTimeString() : 'Never' }}</p>
                    <p><strong>Last Status:</strong> {{ $connection->last_status ?? 'Not tested yet' }}</p>

                    <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:15px;">
                        <form method="POST" action="{{ route('mereswari.test') }}">
                            @csrf
                            <button type="submit" class="btn btn-info" {{ !$connection ? 'disabled' : '' }}>
                                Test Connection
                            </button>
                        </form>
                        <form method="POST" action="{{ route('mereswari.syncNow') }}">
                            @csrf
                            <button type="submit" class="btn btn-success" {{ !$connection ? 'disabled' : '' }}>
                                Sync All Categories &amp; Products Now
                            </button>
                        </form>
                    </div>

                    <hr>
                    <div class="form-group">
                        <label>Incoming Order Webhook URL (paste into MereSwari → Jadid Khata POS)</label>
                        <input type="text" class="form-control" value="{{ $incomingWebhookUrl }}" readonly onclick="this.select()">
                    </div>
                </div>
            </div>

            <div class="box box-default">
                <div class="box-header with-border">
                    <h3 class="box-title">Recent MereSwari Orders Received ({{ count($orders) }})</h3>
                </div>
                <div class="box-body table-responsive no-padding">
                    <table class="table table-hover table-condensed">
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Vertical</th>
                                <th>Status</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($orders as $order)
                                <tr>
                                    <td><code>{{ $order->mereswari_order_id }}</code></td>
                                    <td>{{ $order->vertical ?: '—' }}</td>
                                    <td><span class="label label-success">{{ $order->status }}</span></td>
                                    <td>{{ $order->created_at }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted">No online orders received yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
