<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset Password</title>
    <style>
        body {
            font-family: 'Roboto', Arial, sans-serif;
            background: #f4f5f7;
            margin: 0;
            padding: 0;
            display: flex;
            min-height: 100vh;
            align-items: center;
            justify-content: center;
        }
        .card {
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
            padding: 2.5rem;
            width: 100%;
            max-width: 380px;
        }
        h1 {
            font-size: 1.25rem;
            margin: 0 0 1.5rem;
            color: #212529;
        }
        label {
            display: block;
            font-size: 0.875rem;
            color: #495057;
            margin-bottom: 0.35rem;
        }
        input[type="password"] {
            width: 100%;
            box-sizing: border-box;
            padding: 0.6rem 0.75rem;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-size: 0.95rem;
            margin-bottom: 1rem;
        }
        button {
            width: 100%;
            padding: 0.65rem;
            background: #405189;
            color: #fff;
            border: none;
            border-radius: 4px;
            font-size: 0.95rem;
            cursor: pointer;
        }
        button:hover {
            background: #33426d;
        }
        .success {
            color: #0f5132;
            background: #d1e7dd;
            border: 1px solid #badbcc;
            border-radius: 4px;
            padding: 0.75rem 1rem;
            font-size: 0.9rem;
        }
        .invalid {
            color: #842029;
            background: #f8d7da;
            border: 1px solid #f5c2c7;
            border-radius: 4px;
            padding: 0.75rem 1rem;
            font-size: 0.9rem;
        }
        .errors {
            color: #842029;
            font-size: 0.85rem;
            margin: -0.5rem 0 1rem;
        }
    </style>
</head>
<body>
    <div class="card">
        <h1>Reset your password</h1>

        @if (session('success'))
            <p class="success">{{ session('success') }}</p>
        @elseif (!$tokenValid)
            <p class="invalid">This password reset link is invalid or has expired. Please request a new one from the app.</p>
        @else
            @if (isset($errors) && $errors->any())
                <div class="errors">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('password.reset.update', ['token' => $token, 'email' => $email]) }}">
                @csrf

                <label for="password">New password</label>
                <input type="password" id="password" name="password" required autofocus>

                <label for="password_confirmation">Confirm password</label>
                <input type="password" id="password_confirmation" name="password_confirmation" required>

                <button type="submit">Update password</button>
            </form>
        @endif
    </div>
</body>
</html>
