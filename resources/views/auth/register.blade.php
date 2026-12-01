<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f2c21">
    <title>Create Restaurant Account | EES Restaurant Manager</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">

    <style>
        body {
            min-height: 100vh;
            margin: 0;
            padding: 35px 14px;
            display: grid;
            place-items: center;
            background: linear-gradient(135deg, #0f2c21, #245641);
            font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            color: #26372e;
        }

        .register-card {
            width: 100%;
            max-width: 680px;
            padding: clamp(24px, 5vw, 42px);
            border-radius: 20px;
            background: #fff;
            box-shadow: 0 25px 70px rgba(0,0,0,.25);
        }

        .brand-icon {
            width: 48px;
            height: 48px;
            display: grid;
            place-items: center;
            border-radius: 13px;
            background: #e9a23b;
            color: #173b2d;
            font-size: 21px;
        }

        .heading {
            color: #173b2d;
            font-weight: 800;
            letter-spacing: -.5px;
        }

        .section-heading {
            color: #245641;
            font-size: 14px;
            font-weight: 750;
            padding-bottom: 10px;
            margin: 25px 0 17px;
            border-bottom: 1px solid #e5ece7;
        }

        .form-label {
            font-size: 13px;
            font-weight: 650;
            color: #34473c;
        }

        .form-control {
            min-height: 46px;
            border-radius: 9px;
            border-color: #dfe6e1;
            font-size: 14px;
        }

        .form-control:focus {
            border-color: #245641;
            box-shadow: 0 0 0 3px rgba(36,86,65,.12);
        }

        textarea.form-control {
            min-height: 85px;
        }

        .btn-register {
            min-height: 49px;
            border: 0;
            border-radius: 10px;
            color: #fff;
            background: linear-gradient(135deg, #245641, #173b2d);
            font-weight: 700;
        }

        .btn-register:hover {
            color: #fff;
            background: #173b2d;
        }

        .login-link {
            color: #245641;
            font-weight: 700;
            text-decoration: none;
        }

        .login-link:hover {
            text-decoration: underline;
        }

        .muted {
            color: #738178;
            font-size: 13px;
        }
    </style>
</head>
<body>
    <main class="register-card">
        <div class="d-flex align-items-center gap-3 mb-4">
            <div class="brand-icon">
                <i class="fa-solid fa-utensils"></i>
            </div>
            <div>
                <div class="fw-bold">EES Restaurant Manager</div>
                <div class="muted">by EES Technologies Ghana</div>
            </div>
        </div>

        <h1 class="heading h3 mb-2">Create your restaurant account</h1>
        <p class="muted mb-4">
            Register as a restaurant owner and start managing your operations.
        </p>

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <strong>Please correct the following:</strong>
                <ul class="mb-0 mt-2">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('register.store') }}">
            @csrf

            <h2 class="section-heading">
                <i class="fa-solid fa-user me-2"></i>Owner information
            </h2>

            <div class="row g-3">
                <div class="col-md-6">
                    <label for="name" class="form-label">Full name *</label>
                    <input id="name" name="name" type="text"
                           class="form-control @error('name') is-invalid @enderror"
                           value="{{ old('name') }}" required maxlength="255"
                           autocomplete="name">
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6">
                    <label for="email" class="form-label">Owner email *</label>
                    <input id="email" name="email" type="email"
                           class="form-control @error('email') is-invalid @enderror"
                           value="{{ old('email') }}" required maxlength="255"
                           autocomplete="email">
                    @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6">
                    <label for="password" class="form-label">Password *</label>
                    <input id="password" name="password" type="password"
                           class="form-control @error('password') is-invalid @enderror"
                           required minlength="8" autocomplete="new-password">
                    @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6">
                    <label for="password_confirmation" class="form-label">Confirm password *</label>
                    <input id="password_confirmation" name="password_confirmation"
                           type="password" class="form-control" required minlength="8"
                           autocomplete="new-password">
                </div>
            </div>

            <h2 class="section-heading">
                <i class="fa-solid fa-store me-2"></i>Restaurant information
            </h2>

            <div class="row g-3">
                <div class="col-md-6">
                    <label for="business_name" class="form-label">Restaurant name *</label>
                    <input id="business_name" name="business_name" type="text"
                           class="form-control @error('business_name') is-invalid @enderror"
                           value="{{ old('business_name') }}" required maxlength="255">
                    @error('business_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6">
                    <label for="business_email" class="form-label">Restaurant email</label>
                    <input id="business_email" name="business_email" type="email"
                           class="form-control @error('business_email') is-invalid @enderror"
                           value="{{ old('business_email') }}" maxlength="255">
                    @error('business_email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6">
                    <label for="business_phone" class="form-label">Restaurant phone</label>
                    <input id="business_phone" name="business_phone" type="text"
                           class="form-control @error('business_phone') is-invalid @enderror"
                           value="{{ old('business_phone') }}" maxlength="50">
                    @error('business_phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-12">
                    <label for="business_address" class="form-label">Restaurant address</label>
                    <textarea id="business_address" name="business_address"
                              class="form-control @error('business_address') is-invalid @enderror"
                              maxlength="2000">{{ old('business_address') }}</textarea>
                    @error('business_address') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>

            <button type="submit" class="btn btn-register w-100 mt-4">
                <i class="fa-solid fa-user-plus me-2"></i>Create restaurant account
            </button>
        </form>

        <div class="text-center mt-4 muted">
            Already have an account?
            <a href="{{ route('login') }}" class="login-link">Sign in</a>
        </div>

        <footer class="text-center mt-4 muted">
            &copy; {{ date('Y') }} EES Technologies Ghana. All rights reserved.
        </footer>
    </main>
</body>
</html>
