@php
    $reason = trim((string) ($exception?->getMessage() ?? ''));
    $signedIn = auth('web')->check();
@endphp
@if ($signedIn && ($reason === '' || strcasecmp($reason, 'Forbidden') === 0))
    {{-- Permission denied for a signed-in user: let them sign in as someone else. --}}
    @include('errors.403-switch-account', [
        'user' => auth('web')->user(),
        'target' => '/' . ltrim(request()->path(), '/'),
    ])
@else
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>403 – Forbidden</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f4f5f7; margin: 0; display: grid; place-items: center; min-height: 100vh; color: #1f2937; }
        .card { background: #fff; padding: 2rem; border-radius: 12px; box-shadow: 0 4px 24px rgba(0,0,0,.08); max-width: 28rem; width: calc(100% - 2rem); text-align: center; }
        h1 { margin: 0 0 .5rem; font-size: 3rem; }
        p { color: #4b5563; line-height: 1.5; }
    </style>
</head>
<body>
<div class="card">
    <h1>403</h1>
    <p>{{ $reason !== '' ? $reason : 'Forbidden' }}</p>
</div>
</body>
</html>
@endif
