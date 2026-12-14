<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>403 – Access denied</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f4f5f7; margin: 0; display: grid; place-items: center; min-height: 100vh; color: #1f2937; }
        .card { background: #fff; padding: 2rem; border-radius: 12px; box-shadow: 0 4px 24px rgba(0,0,0,.08); max-width: 28rem; width: calc(100% - 2rem); text-align: center; }
        h1 { margin: 0 0 .5rem; font-size: 3rem; }
        p { color: #4b5563; line-height: 1.5; }
        .actions { display: flex; gap: .75rem; justify-content: center; margin-top: 1.5rem; flex-wrap: wrap; }
        button, a.btn { font: inherit; padding: .6rem 1.1rem; border-radius: 8px; border: 1px solid #d1d5db; background: #fff; color: inherit; cursor: pointer; text-decoration: none; }
        button.primary { background: #2563eb; border-color: #2563eb; color: #fff; }
    </style>
</head>
<body>
<div class="card">
    <h1>403</h1>
    <p>You're signed in as <strong>{{ $user->email ?? $user->name ?? 'this account' }}</strong>, which doesn't have access to this page.</p>
    <div class="actions">
        <form method="POST" action="{{ route('switch-account') }}">
            @csrf
            <input type="hidden" name="target" value="{{ $target }}">
            <button type="submit" class="primary">Sign in as a different user</button>
        </form>
        <a class="btn" href="javascript:history.back()">Go back</a>
    </div>
</div>
</body>
</html>
