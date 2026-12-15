<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Ride Report {{ $request->id }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111; }
        h1 { font-size: 18px; margin-bottom: 4px; }
        h2 { font-size: 14px; margin-top: 18px; border-bottom: 1px solid #ccc; padding-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #ddd; padding: 6px; text-align: left; vertical-align: top; }
        th { background: #f5f5f5; }
        .muted { color: #666; }
    </style>
</head>
<body>
    <h1>Ride Report</h1>
    <p class="muted">Request ID: {{ $dossier['overview']['id'] ?? $request->id }}</p>

    <h2>Overview</h2>
    <table>
        <tr><th>Status</th><td>{{ $dossier['overview']['status'] ?? '' }}</td></tr>
        <tr><th>Type</th><td>{{ $dossier['overview']['ride_type'] ?? '' }} / {{ $dossier['overview']['transport_type'] ?? '' }}</td></tr>
        <tr><th>Zone / Vehicle</th><td>{{ $dossier['overview']['zone'] ?? '' }} / {{ $dossier['overview']['vehicle_type'] ?? '' }}</td></tr>
        <tr><th>Duration</th><td>{{ $dossier['overview']['duration']['label'] ?? '' }}</td></tr>
        <tr><th>Distance</th><td>{{ $dossier['overview']['distance'] ?? '' }}</td></tr>
    </table>

    <h2>Customer</h2>
    @if(!empty($dossier['customer']))
    <table>
        <tr><th>Name</th><td>{{ $dossier['customer']['name'] ?? '' }}</td></tr>
        <tr><th>Mobile</th><td>{{ $dossier['customer']['mobile'] ?? '' }}</td></tr>
        <tr><th>Email</th><td>{{ $dossier['customer']['email'] ?? '' }}</td></tr>
    </table>
    @else
    <p class="muted">No customer</p>
    @endif

    <h2>Driver</h2>
    @if(!empty($dossier['driver']))
    <table>
        <tr><th>Name</th><td>{{ $dossier['driver']['name'] ?? '' }}</td></tr>
        <tr><th>Mobile</th><td>{{ $dossier['driver']['mobile'] ?? '' }}</td></tr>
        <tr><th>Vehicle</th><td>{{ $dossier['driver']['vehicle_type'] ?? '' }} {{ $dossier['driver']['vehicle_number'] ?? '' }}</td></tr>
    </table>
    @else
    <p class="muted">No driver assigned</p>
    @endif

    <h2>Fare</h2>
    <table>
        <tr><th></th><th>Estimated</th><th>Final</th></tr>
        <tr>
            <th>Total</th>
            <td>{{ $dossier['fare']['estimated']['total_amount'] ?? '—' }}</td>
            <td>{{ $dossier['fare']['final']['total_amount'] ?? '—' }}</td>
        </tr>
        <tr>
            <th>Delta</th>
            <td colspan="2">{{ $dossier['fare']['delta_total'] ?? '—' }}</td>
        </tr>
    </table>

    <h2>Timeline</h2>
    <table>
        <tr><th>When</th><th>Event</th><th>Source</th></tr>
        @foreach(($dossier['timeline'] ?? []) as $row)
            <tr>
                <td>{{ $row['occurred_at'] ?? '' }}</td>
                <td>{{ $row['event'] ?? '' }}</td>
                <td>{{ $row['source'] ?? '' }}</td>
            </tr>
        @endforeach
    </table>
</body>
</html>
