<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #222; }
        h1 { font-size: 15px; margin: 0 0 2px; }
        .muted { color: #777; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #ddd; padding: 3px 4px; text-align: left; }
        th { background: #f2f2f2; }
        .summary td { border: 0; padding: 1px 8px 1px 0; }
    </style>
</head>
<body>
<h1>{{ $title }}</h1>
<div class="muted">{{ $period }}</div>
<table class="summary" style="width:auto; margin-bottom:10px;">
    @foreach ($summary as $key => $value)
        <tr><td><strong>{{ ucfirst(str_replace('_', ' ', $key)) }}</strong></td><td>{{ $value }}</td></tr>
    @endforeach
</table>
<table>
    <thead><tr>@foreach ($columns as $c)<th>{{ $c['label'] }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($rows as $row)
        <tr>@foreach ($columns as $c)<td>{{ $row[$c['key']] ?? '' }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ count($columns) }}">Nothing in this period.</td></tr>
    @endforelse
    </tbody>
</table>
</body>
</html>
