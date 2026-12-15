<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pharmacy Invoice {{ $data['order_no'] ?? '' }}</title>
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
        table.items td.num, table.items th.num { text-align: right; }
        .totals { margin-top: 16px; width: 100%; max-width: 320px; margin-left: auto; }
        .totals .line { display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px; }
        .totals .grand { font-size: 18px; font-weight: 700; border-top: 2px solid #111; margin-top: 8px; padding-top: 10px; }
        .footer { margin-top: 28px; padding-top: 16px; border-top: 1px solid #eee; }
        @media print {
            body { background: #fff; }
            .wrap { margin: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
<div id="invoiceContent" class="wrap">
    <div class="pad">
        <div class="row">
            <div>
                <div class="muted">{{ $data['formatted_completed_at'] ?? ($data['created_at'] ?? '') }}</div>
                <h1>{{ $data['currency_symbol'] ?? '₹' }}{{ number_format((float) ($data['total_price'] ?? 0), 2) }}</h1>
                <div class="muted">Order {{ $data['order_no'] ?? '' }}</div>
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
                @if (!empty($data['customer_email']))
                    <div class="muted">{{ $data['customer_email'] }}</div>
                @endif
                @if (!empty($data['delivery_address']))
                    <div style="margin-top:8px">{{ $data['delivery_address'] }}</div>
                @endif
            </div>
            <div style="flex:1">
                <h2>Store</h2>
                <div>{{ $data['store_name'] ?? 'Store' }}</div>
                <div class="muted">{{ $data['store_phone'] ?? '' }}</div>
                @if (!empty($data['store_address']))
                    <div style="margin-top:8px">{{ $data['store_address'] }}</div>
                @endif
            </div>
        </div>

        <table class="items">
            <thead>
                <tr>
                    <th>Item</th>
                    <th class="num">Qty</th>
                    <th class="num">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse(($data['items'] ?? []) as $item)
                    <tr>
                        <td>
                            {{ $item['name'] ?? 'Item' }}
                            @if (!empty($item['notes']))
                                <div class="muted">{{ $item['notes'] }}</div>
                            @endif
                        </td>
                        <td class="num">{{ $item['quantity'] ?? 1 }}</td>
                        <td class="num">{{ $data['currency_symbol'] ?? '₹' }}{{ number_format((float) ($item['line_total'] ?? 0), 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="muted">No line items</td></tr>
                @endforelse
            </tbody>
        </table>

        <div class="totals">
            <div class="line"><span>Subtotal</span><span>{{ $data['currency_symbol'] ?? '₹' }}{{ number_format((float) ($data['base_price'] ?? 0), 2) }}</span></div>
            <div class="line"><span>Delivery fee</span><span>{{ $data['currency_symbol'] ?? '₹' }}{{ number_format((float) ($data['delivery_fee'] ?? 0), 2) }}</span></div>
            @if ((float) ($data['discount'] ?? 0) > 0)
                <div class="line"><span>Discount</span><span>-{{ $data['currency_symbol'] ?? '₹' }}{{ number_format((float) $data['discount'], 2) }}</span></div>
            @endif
            @if ((float) ($data['service_tax'] ?? 0) > 0)
                <div class="line"><span>Tax</span><span>{{ $data['currency_symbol'] ?? '₹' }}{{ number_format((float) $data['service_tax'], 2) }}</span></div>
            @endif
            @if ((float) ($data['convenience_fee'] ?? 0) > 0)
                <div class="line"><span>Convenience fee</span><span>{{ $data['currency_symbol'] ?? '₹' }}{{ number_format((float) $data['convenience_fee'], 2) }}</span></div>
            @endif
            <div class="line grand"><span>Total</span><span>{{ $data['currency_symbol'] ?? '₹' }}{{ number_format((float) ($data['total_price'] ?? 0), 2) }}</span></div>
            <div class="line muted">
                <span>Payment</span>
                <span>{{ strtoupper((string) ($data['payment_method'] ?? '—')) }} · {{ !empty($data['is_paid']) ? 'Paid' : 'Unpaid' }}</span>
            </div>
        </div>

        <div class="footer muted">
            Status: {{ $data['status_label'] ?? ($data['status'] ?? '') }}
            @if (!empty($data['request_number']))
                · Trip {{ $data['request_number'] }}
            @endif
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.9.2/html2pdf.bundle.min.js"></script>
<script>
document.addEventListener("DOMContentLoaded", function () {
    const invoiceDiv = document.getElementById("invoiceContent");
    const images = invoiceDiv.getElementsByTagName("img");
    let loadedImages = 0;

    function generatePDF() {
        if (loadedImages === images.length) {
            const opt = {
                margin: 0.3,
                filename: `pharmacy_customer_invoice_{{ $data['order_no'] ?? 'order' }}.pdf`,
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true },
                jsPDF: { unit: 'in', format: 'letter', orientation: 'portrait' }
            };
            html2pdf().from(invoiceDiv).set(opt).save().then(() => {
                window.location.href = document.referrer || "{{ url('/pharmacy-delivery/admin/orders') }}";
            });
        }
    }

    if (images.length === 0) {
        generatePDF();
    } else {
        Array.from(images).forEach((img) => {
            if (img.complete) {
                loadedImages++;
                generatePDF();
            } else {
                img.addEventListener('load', () => { loadedImages++; generatePDF(); });
                img.addEventListener('error', () => { loadedImages++; generatePDF(); });
            }
        });
    }
});
</script>
</body>
</html>
