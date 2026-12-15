<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Courier Driver Statement {{ $data['order_no'] ?? '' }}</title>
    <style>
        body { margin: 0; padding: 0; background: #eee; font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; color: #333; }
        .wrap { max-width: 720px; margin: 24px auto; background: #fff; border-radius: 6px; overflow: hidden; }
        .pad { padding: 28px 32px; }
        .muted { color: #707070; font-size: 13px; }
        .row { display: flex; justify-content: space-between; gap: 16px; }
        .logo { max-width: 140px; height: auto; }
        h1 { margin: 8px 0 4px; font-size: 28px; }
        h2 { margin: 0 0 12px; font-size: 16px; }
        .totals { margin-top: 24px; width: 100%; max-width: 360px; margin-left: auto; }
        .totals .line { display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px; }
        .totals .grand { font-size: 18px; font-weight: 700; border-top: 2px solid #111; margin-top: 8px; padding-top: 10px; }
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
                <h1>{{ $cur }}{{ number_format((float) ($data['driver_total_with_tip'] ?? 0), 2) }}</h1>
                <div class="muted">Driver statement · Courier order {{ $data['order_no'] ?? '' }}</div>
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
                <h2>Driver</h2>
                <div>{{ $data['driver_name'] ?? '—' }}</div>
                <div class="muted">{{ $data['driver_mobile'] ?? '' }}</div>
            </div>
            <div style="flex:1">
                <h2>Job</h2>
                <div>{{ count($data['stops'] ?? []) }} stops · {{ number_format((float) ($data['distance_km'] ?? 0), 1) }} km</div>
                <div class="muted">Customer {{ $data['customer_name'] ?? '' }}</div>
            </div>
        </div>

        <div class="totals">
            <div class="line"><span>Job total paid by the customer</span><span>{{ $cur }}{{ number_format((float) ($data['total_price'] ?? 0), 2) }}</span></div>
            <div class="line"><span>Platform share</span><span>-{{ $cur }}{{ number_format((float) ($data['platform_amount'] ?? 0), 2) }}</span></div>
            <div class="line"><span>Delivery earnings</span><span>{{ $cur }}{{ number_format((float) ($data['driver_amount'] ?? 0), 2) }}</span></div>
            @if ((float) ($data['tip'] ?? 0) > 0)
                <div class="line"><span>Tip (all yours)</span><span>{{ $cur }}{{ number_format((float) $data['tip'], 2) }}</span></div>
            @endif
            <div class="line grand"><span>Total earned</span><span>{{ $cur }}{{ number_format((float) ($data['driver_total_with_tip'] ?? 0), 2) }}</span></div>
            <div class="line muted">
                <span>Customer paid</span>
                <span>{{ strtoupper((string) ($data['payment_method'] ?: '—')) }}{{ ($data['payment_method'] ?? '') === 'cash' ? ' · collected by the driver' : '' }}</span>
            </div>
            @if ((float) ($data['cod_amount'] ?? 0) > 0)
                <div class="line muted"><span>Goods cash collected (owed to the sender)</span><span>{{ $cur }}{{ number_format((float) $data['cod_amount'], 2) }}</span></div>
            @endif
        </div>
    </div>
</div>
</body>
</html>
