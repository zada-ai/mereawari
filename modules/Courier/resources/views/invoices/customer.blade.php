<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Courier Invoice {{ $data['order_no'] ?? '' }}</title>
    <style>
        body { margin: 0; padding: 0; background: #eee; font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; color: #333; }
        .wrap { max-width: 720px; margin: 24px auto; background: #fff; border-radius: 6px; overflow: hidden; }
        .pad { padding: 28px 32px; }
        .muted { color: #707070; font-size: 13px; }
        .row { display: flex; justify-content: space-between; gap: 16px; }
        .logo { max-width: 140px; height: auto; }
        h1 { margin: 8px 0 4px; font-size: 28px; }
        h2 { margin: 0 0 12px; font-size: 16px; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 16px; }
        table.items th, table.items td { padding: 10px 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 14px; }
        table.items th { color: #707070; font-weight: 600; }
        .totals { margin-top: 16px; width: 100%; max-width: 320px; margin-left: auto; }
        .totals .line { display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px; }
        .totals .grand { font-size: 18px; font-weight: 700; border-top: 2px solid #111; margin-top: 8px; padding-top: 10px; }
        .footer { margin-top: 28px; padding-top: 16px; border-top: 1px solid #eee; }
        @media print { body { background: #fff; } .wrap { margin: 0; } }
    </style>
</head>
<body>
@php($cur = $data['currency_symbol'] ?? '₹')
<div id="invoiceContent" class="wrap">
    <div class="pad">
        <div class="row">
            <div>
                <div class="muted">{{ $data['formatted_completed_at'] ?? ($data['created_at'] ?? '') }}</div>
                <h1>{{ $cur }}{{ number_format((float) ($data['total_price'] ?? 0), 2) }}</h1>
                <div class="muted">
                    Courier order {{ $data['order_no'] ?? '' }}
                    @if (!empty($data['return_of_no'])) · Return of {{ $data['return_of_no'] }} @endif
                </div>
            </div>
            <div style="text-align:right">
                @if (!empty($logo?->value))
                    <img class="logo" src="{{ asset('storage/uploads/system-admin/logo/' . $logo->value) }}" alt="Logo">
                @else
                    <strong>{{ $invoice['mail_from_name'] ?? config('app.name') }}</strong>
                @endif
            </div>
        </div>

        <div class="row" style="margin-top: 28px;">
            <div style="flex:1">
                <h2>Customer</h2>
                <div>{{ $data['customer_name'] ?? 'Customer' }}</div>
                <div class="muted">{{ $data['customer_mobile'] ?? '' }}</div>
                @if (!empty($data['customer_email']))<div class="muted">{{ $data['customer_email'] }}</div>@endif
            </div>
            <div style="flex:1">
                <h2>Delivered by</h2>
                <div>{{ $data['driver_name'] ?? '—' }}</div>
                <div class="muted">{{ $data['driver_mobile'] ?? '' }}</div>
                <div class="muted">{{ number_format((float) ($data['distance_km'] ?? 0), 1) }} km · {{ ucfirst((string) ($data['service_level'] ?? '')) }}</div>
            </div>
        </div>

        <table class="items">
            <thead><tr><th>Route</th><th>Address</th></tr></thead>
            <tbody>
                @foreach (($data['stops'] ?? []) as $stop)
                    <tr>
                        <td>{{ $stop['type'] === 'pickup' ? 'Pickup' : 'Drop-off' }}</td>
                        <td>{{ $stop['address'] }}@if (!empty($stop['contact'])) <div class="muted">{{ $stop['contact'] }}</div>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if (!empty($data['parcels']))
            <table class="items">
                <thead><tr><th>Parcel</th><th>Type</th></tr></thead>
                <tbody>
                    @foreach ($data['parcels'] as $parcel)
                        <tr><td>{{ $parcel['description'] }}</td><td class="muted">{{ $parcel['category'] ?? '—' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="totals">
            <div class="line"><span>Base fare</span><span>{{ $cur }}{{ number_format((float) ($data['base_fare'] ?? 0), 2) }}</span></div>
            <div class="line"><span>Distance</span><span>{{ $cur }}{{ number_format((float) ($data['distance_fare'] ?? 0), 2) }}</span></div>
            @if ((float) ($data['extra_stop_fare'] ?? 0) > 0)
                <div class="line"><span>Extra stops</span><span>{{ $cur }}{{ number_format((float) $data['extra_stop_fare'], 2) }}</span></div>
            @endif
            @if ((float) ($data['size_fare'] ?? 0) > 0)
                <div class="line"><span>Parcel size &amp; type</span><span>{{ $cur }}{{ number_format((float) $data['size_fare'], 2) }}</span></div>
            @endif
            @if ((float) ($data['surcharge'] ?? 0) > 0)
                <div class="line"><span>Service surcharge</span><span>{{ $cur }}{{ number_format((float) $data['surcharge'], 2) }}</span></div>
            @endif
            @if ((float) ($data['discount'] ?? 0) > 0)
                <div class="line"><span>Discount @if (!empty($data['promo_code']))({{ $data['promo_code'] }})@endif</span><span>-{{ $cur }}{{ number_format((float) $data['discount'], 2) }}</span></div>
            @endif
            @if ((float) ($data['service_tax'] ?? 0) > 0)
                <div class="line"><span>Tax</span><span>{{ $cur }}{{ number_format((float) $data['service_tax'], 2) }}</span></div>
            @endif
            <div class="line grand"><span>Total</span><span>{{ $cur }}{{ number_format((float) ($data['total_price'] ?? 0), 2) }}</span></div>
            @if ((float) ($data['tip'] ?? 0) > 0)
                <div class="line"><span>Tip to the driver</span><span>{{ $cur }}{{ number_format((float) $data['tip'], 2) }}</span></div>
            @endif
            @if ((float) ($data['partial_refund'] ?? 0) > 0)
                <div class="line"><span>Refunded for undelivered parcels</span><span>-{{ $cur }}{{ number_format((float) $data['partial_refund'], 2) }}</span></div>
            @endif
            <div class="line muted">
                <span>Payment</span>
                <span>{{ strtoupper((string) ($data['payment_method'] ?: '—')) }} · {{ !empty($data['is_paid']) ? 'Paid' : 'Paid on delivery' }}</span>
            </div>
            @if ((float) ($data['cod_amount'] ?? 0) > 0)
                <div class="line muted"><span>Cash collected for the sender</span><span>{{ $cur }}{{ number_format((float) $data['cod_amount'], 2) }}</span></div>
            @endif
        </div>

        <div class="footer muted">Delivered · thank you for using {{ $invoice['mail_from_name'] ?? config('app.name') }}</div>
    </div>
</div>
</body>
</html>
