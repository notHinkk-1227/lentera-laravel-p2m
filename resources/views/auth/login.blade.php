<!DOCTYPE html>
<html lang="id" data-bs-theme="dark" data-palette="duo">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk | LENTERA &amp; MAESTRO</title>
    <x-theme-head />
</head>
<body class="bg-body-tertiary">
<div class="container-fluid">
    <div class="row justify-content-center pt-5">
        <div class="col-11 col-sm-8 col-md-5 col-lg-4 col-xl-3">
            <h1 class="h4 d-flex justify-content-center align-items-center gap-2 mb-4">
                <x-brand />
            </h1>
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h2 class="h5 mb-1">Masuk</h2>
                    <p class="text-body-secondary small">Khusus admin Biro P2M.</p>

                    @if (session('error'))
                        <div class="alert alert-warning py-2 small">{{ session('error') }}</div>
                    @endif

                    <form method="POST" action="{{ route('login.attempt') }}" novalidate>
                        @csrf
                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" id="email" name="email" value="{{ old('email') }}"
                                   class="form-control @error('email') is-invalid @enderror"
                                   autocomplete="username" autofocus required>
                            @error('email')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="mb-3">
                            <label for="password" class="form-label">Kata sandi</label>
                            <input type="password" id="password" name="password"
                                   class="form-control @error('password') is-invalid @enderror"
                                   autocomplete="current-password" required>
                            @error('password')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <button type="submit" class="btn btn-lentera w-100">
                            <i class="bi bi-box-arrow-in-right me-1"></i> Masuk
                        </button>
                    </form>
                </div>
            </div>
            <p class="text-center small mt-3"><a href="{{ route('home') }}">Kembali ke situs publik</a></p>
        </div>
    </div>
</div>
</body>
</html>
