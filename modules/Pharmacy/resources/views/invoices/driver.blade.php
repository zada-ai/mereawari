<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Driver Pharmacy Invoice {{ $data['order_no'] ?? '' }}</title>
    <style>
        body { margin: 0; padding: 0; background: #eee; font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; color: #333; }
        .wrap { max-width: 720px; margin: 24px auto; background: #fff; border-radius: 6px; overflow: hidden; }
        .pad { padding: 28px 32px; }
        .muted { color: #707070; font-size: 13px; }
        .row { display: flex; justify-content: space-between; gap: 16px; }
        .logo { max-width: 140px; height: auto; }
        h1 { margin: 8px 0 4px; font-size: 28px; }
        h2 { margin: 0 0 12px; font-size: 16px; }
        .card { background: #f8f9fb; border-radius: 8px; padding: 16px; margin-top: 16px; }
        .line { display: flex; justify-content: space-between; padding: 8px 0; font-size: 14px; border-bottom: 1px solid #eee; }
        .line:last-child { border-bottom: none; }
        .grand { font-size: 18px; font-weight: 700; }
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
                <h1>{{ $data['currency_symbol'] ?? '₹' }}{{ number_format((float) ($data['delivery_fee_driver_amount'] ?? 0), 2) }}</h1>
                <div class="muted">Driver earnings · Order {{ $data['order_no'] ?? '' }}</div>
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
                <div>{{ $data['driver_name'] ?? 'Driver' }}</div>
                <div class="muted">{{ $data['driver_mobile'] ?? '' }}</div>
            </div>
            <div style="flex:1">
                <h2>Trip</h2>
                <div>{{ $data['request_number'] ?? ($data['request_id'] ?? '—') }}</div>
                <div class="muted">{{ $data['store_name'] ?? 'Store' }} → Customer</div>
            </div>
        </div>

        <div class="card">
            @if (!empty($data['pick_address']))
                <div class="line"><span>Pickup</span><span style="text-align:right;max-width:60%">{{ $data['pick_address'] }}</span></div>
            @endif
            @if (!empty($data['drop_address']) || !empty($data['delivery_address']))
                <div class="line"><span>Drop</span><span style="text-align:right;max-width:60%">{{ $data['drop_address'] ?? $data['delivery_address'] }}</span></div>
            @endif
            <div class="line"><span>Delivery fee (total)</span><span>{{ $data['currency_symbol'] ?? '₹' }}{{ number_format((float) ($data['delivery_fee'] ?? 0), 2) }}</span></div>
            <div class="line"><span>Platform share</span><span>{{ $data['currency_symbol'] ?? '₹' }}{{ number_format((float) ($data['delivery_fee_platform_amount'] ?? 0), 2) }}</span></div>
            <div class="line grand"><span>Driver share</span><span>{{ $data['currency_symbol'] ?? '₹' }}{{ number_format((float) ($data['delivery_fee_driver_amount'] ?? 0), 2) }}</span></div>
        </div>

        <div class="footer muted">
            Order {{ $data['order_no'] ?? '' }} · {{ $data['status_label'] ?? ($data['status'] ?? '') }}
            · Customer {{ $data['customer_name'] ?? '' }}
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
                filename: `pharmacy_driver_invoice_{{ $data['order_no'] ?? 'order' }}.pdf`,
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
