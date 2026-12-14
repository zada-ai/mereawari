<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $data['type'] === 'seller' ? 'Seller copy' : 'Invoice' }} {{ $data['order_no'] }}</title>
    <style>
        body { margin: 0; background: #eee; font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; color: #333; }
        .wrap { max-width: 760px; margin: 24px auto; background: #fff; border-radius: 6px; }
        .pad { padding: 28px 32px; }
        .muted { color: #707070; font-size: 13px; }
        .row { display: flex; justify-content: space-between; gap: 16px; }
        .logo { max-width: 140px; height: auto; }
        h1 { margin: 8px 0 4px; font-size: 26px; }
        h2 { margin: 0 0 8px; font-size: 16px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 8px; border-bottom: 1px solid #eee; text-align: left; font-size: 13px; }
        th { color: #707070; font-weight: 600; }
        .num { text-align: right; }
        .section { margin-top: 28px; }
        .totals { margin-left: auto; max-width: 320px; margin-top: 12px; }
        .line { display: flex; justify-content: space-between; padding: 5px 0; font-size: 14px; }
        .grand { font-size: 18px; font-weight: 700; border-top: 2px solid #111; margin-top: 8px; padding-top: 10px; }
        .bar { max-width: 760px; margin: 16px auto 0; text-align: right; }
        .bar button { padding: 8px 16px; border: 0; border-radius: 4px; background: #405189; color: #fff; cursor: pointer; }
        @media print { body { background: #fff; } .wrap { margin: 0; } .bar { display: none; } }
    </style>
</head>
@php($c = $data['currency_symbol'])
@php($m = fn ($v) => $c.number_format((float) $v, 2))
<body>
<div class="bar"><button onclick="window.print()">Print / save as PDF</button></div>
<div class="wrap"><div class="pad">
    <div class="row">
        <div>
            <div class="muted">{{ $data['type'] === 'seller' ? 'SELLER COPY' : 'TAX INVOICE' }} · {{ $data['delivered_at'] }}</div>
            <h1>{{ $m($data['totals']['total']) }}</h1>
            <div class="muted">Order {{ $data['order_no'] }} · placed {{ $data['placed_at'] }}</div>
        </div>
        <div style="text-align:right">
            @if (!empty($logo?->value))
                <img class="logo" src="{{ asset('storage/uploads/system-admin/logo/' . $logo->value) }}" alt="Logo" onerror="this.style.display='none'">
            @else
                <strong>{{ $invoice['mail_from_name'] ?? config('app.name') }}</strong>
            @endif
        </div>
    </div>

    <div class="row" style="margin-top: 24px;">
        <div style="flex:1">
            <h2>Billed to</h2>
            <div>{{ $data['customer']['name'] }}</div>
            <div class="muted">{{ $data['customer']['mobile'] }}</div>
            @if (!empty($data['customer']['email']))<div class="muted">{{ $data['customer']['email'] }}</div>@endif
            <div style="margin-top:6px">{{ $data['customer']['address'] }}</div>
        </div>
        <div style="flex:1">
            <h2>Payment</h2>
            <div>{{ strtoupper($data['payment_method'] ?: '—') }} · {{ $data['is_paid'] ? 'Paid' : 'Unpaid' }}</div>
        </div>
    </div>

    @foreach ($data['sections'] as $s)
        <div class="section">
            <h2>Sold by {{ $s['seller']['name'] }} <span class="muted">· {{ $s['sub_order_no'] }}</span></h2>
            @if (!empty($s['seller']['address']))<div class="muted">{{ $s['seller']['address'] }}</div>@endif
            <table>
                <thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Price</th><th class="num">Tax</th><th class="num">Amount</th></tr></thead>
                <tbody>
                @foreach ($s['items'] as $i)
                    <tr>
                        <td>{{ $i['name'] }}@if ($i['variant']) <span class="muted">· {{ $i['variant'] }}</span>@endif @if ($i['sku'])<div class="muted">{{ $i['sku'] }}</div>@endif</td>
                        <td class="num">{{ $i['quantity'] }}</td>
                        <td class="num">{{ $m($i['unit_price']) }}</td>
                        <td class="num">{{ $m($i['tax']) }}</td>
                        <td class="num">{{ $m($i['line_total']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="totals">
                <div class="line"><span>Items</span><span>{{ $m($s['items_total']) }}</span></div>
                <div class="line"><span>Tax</span><span>{{ $m($s['tax_total']) }}</span></div>
                <div class="line"><span>Shipping</span><span>{{ $m($s['shipping_fee']) }}</span></div>
                @if ((float) $s['handling_fee'] > 0)<div class="line"><span>Handling</span><span>{{ $m($s['handling_fee']) }}</span></div>@endif
                @if ((float) $s['discount_total'] > 0)<div class="line"><span>Promo discount</span><span>-{{ $m($s['discount_total']) }}</span></div>@endif
                @if ((float) $s['platform_fee'] > 0)<div class="line"><span>Convenience fee</span><span>{{ $m($s['platform_fee']) }}</span></div>@endif
                <div class="line"><strong>Share total</strong><strong>{{ $m($s['total']) }}</strong></div>
                @if ((float) $s['refunded'] > 0)<div class="line"><span>Refunded</span><span>-{{ $m($s['refunded']) }}</span></div>@if (count($data['sections']) === 1)<div class="line"><strong>Net paid</strong><strong>{{ $m($s['total'] - $s['refunded']) }}</strong></div>@endif @endif
                @if (isset($s['commission']))
                    <div class="line muted"><span>Platform commission</span><span>{{ $m($s['commission']) }}</span></div>
                    <div class="line muted"><span>Seller net</span><span>{{ $m($s['seller_net']) }}</span></div>
                @endif
            </div>
        </div>
    @endforeach

    @if (count($data['sections']) > 1)
    <div class="totals" style="margin-top: 24px;">
        <div class="line"><span>Items</span><span>{{ $m($data['totals']['items']) }}</span></div>
        <div class="line"><span>Tax</span><span>{{ $m($data['totals']['tax']) }}</span></div>
        <div class="line"><span>Shipping</span><span>{{ $m($data['totals']['shipping']) }}</span></div>
        @if ($data['totals']['handling'] > 0)<div class="line"><span>Handling</span><span>{{ $m($data['totals']['handling']) }}</span></div>@endif
        @if ($data['totals']['discount'] > 0)<div class="line"><span>Promo discount{{ $data['totals']['promo_code'] ? ' ('.$data['totals']['promo_code'].')' : '' }}</span><span>-{{ $m($data['totals']['discount']) }}</span></div>@endif
        @if ($data['totals']['platform_fee'] > 0)<div class="line"><span>Convenience fee</span><span>{{ $m($data['totals']['platform_fee']) }}</span></div>@endif
        <div class="line grand"><span>Total</span><span>{{ $m($data['totals']['total']) }}</span></div>
        @if ($data['totals']['refunded'] > 0)
            <div class="line"><span>Refunded</span><span>-{{ $m($data['totals']['refunded']) }}</span></div>
            <div class="line"><strong>Net paid</strong><strong>{{ $m($data['totals']['net']) }}</strong></div>
        @endif
    </div>
    @endif
    @if ($data['partial'])
        <p class="muted" style="margin-top:20px">Other parts of this order are not on this invoice because they are not delivered (yet) or were cancelled. They are invoiced or refunded separately.</p>
    @endif
</div></div>
</body>
</html>
