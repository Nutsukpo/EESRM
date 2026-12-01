<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>EES Platform Administration</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 20px;
            background: linear-gradient(135deg, #101b2d, #243b55);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }
        .login-card {
            width: 100%;
            max-width: 430px;
            padding: 36px;
            border-radius: 18px;
            background: white;
            box-shadow: 0 25px 70px rgba(0,0,0,.25);
        }
        .brand {
            color: #173b2d;
            font-weight: 800;
        }
        .form-control {
            min-height: 47px;
        }
        .btn-platform {
            min-height: 48px;
            background: #173b2d;
            color: white;
            font-weight: 700;
        }
        .btn-platform:hover {
            background: #245641;
            color: white;
        }
    </style>
</head>
<body>
    <main class="login-card">
        <div class="mb-4">
            <div class="brand fs-4">EES Technologies Ghana</div>
            <div class="text-secondary small">Restaurant Manager · Platform Administration</div>
        </div>

        <h1 class="h4 fw-bold">Administrator sign in</h1>
        <p class="text-secondary small mb-4">
            Restricted access for authorised EES platform administrators.
        </p>

        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('platform.login.store') }}">
            @csrf

            <div class="mb-3">
                <label for="email" class="form-label">Administrator email</label>
                <input id="email" name="email" type="email"
                       class="form-control" value="{{ old('email') }}"
                       autocomplete="username" required autofocus>
            </div>

            <div class="mb-3">
                <label for="password" class="form-label">Password</label>
                <input id="password" name="password" type="password"
                       class="form-control" autocomplete="current-password"
                       required>
            </div>

            <div class="form-check mb-4">
                <input class="form-check-input" type="checkbox"
                       name="remember" id="remember" value="1">
                <label class="form-check-label small" for="remember">
                    Remember me
                </label>
            </div>

            <button class="btn btn-platform w-100" type="submit">
                Sign in to platform
            </button>
        </form>

        <div class="text-center text-secondary small mt-4">
            &copy; {{ date('Y') }} EES Technologies Ghana
        </div>
    </main>
</body>
</html>
