@php
    $navSearch = match (true) {
        request()->routeIs('articles.*') => ['action' => route('lentera.index'), 'label' => 'Cari karya'],
        request()->routeIs('maestro.show') => ['action' => route('maestro.index'), 'label' => 'Cari dosen'],
        default => null,
    };
@endphp
<!DOCTYPE html>
<html lang="id" data-bs-theme="dark" data-palette="duo">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title', 'LENTERA') | Universitas Widyatama</title>
    <x-theme-head />
    @stack('head')
</head>
<body class="d-flex flex-column min-vh-100">
<nav class="navbar navbar-expand-lg sticky-top bg-body border-bottom site-navbar" aria-label="Navigasi utama">
    <div class="container-fluid px-lg-5">
        <a class="navbar-brand d-flex align-items-center gap-2 me-0" href="{{ route('home') }}">
            <x-brand />
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navUtama"
                aria-controls="navUtama" aria-expanded="false" aria-label="Buka menu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navUtama">
            <ul class="navbar-nav site-nav-links">
                @foreach ([['home', ['home'], 'Beranda'], ['lentera.index', ['lentera.*', 'articles.*'], 'LENTERA'], ['maestro.index', ['maestro.*'], 'MAESTRO'], ['riset-match', ['riset-match', 'riset-match.*'], 'Riset Match']] as [$routeName, $match, $label])
                    <li class="nav-item">
                        <a class="nav-link @if (request()->routeIs(...$match)) active @endif" @if (request()->routeIs(...$match)) aria-current="page" @endif href="{{ route($routeName) }}">{{ $label }}</a>
                    </li>
                @endforeach
            </ul>
            <div class="site-nav-end ms-lg-auto">
                {{-- Tiap bagian punya pencarian sendiri: halaman karya mencari di LENTERA, halaman dosen di MAESTRO. --}}
                @if ($navSearch !== null)
                    <form action="{{ $navSearch['action'] }}" method="GET" role="search" class="site-nav-search">
                        <label for="cari-navbar" class="visually-hidden">{{ $navSearch['label'] }}</label>
                        <div class="input-group input-group-sm">
                            <input type="search" id="cari-navbar" name="q" class="form-control" placeholder="{{ $navSearch['label'] }}" maxlength="100">
                            <button type="submit" class="btn btn-outline-secondary" aria-label="Cari"><i class="bi bi-search"></i></button>
                        </div>
                    </form>
                @endif
                <div class="site-nav-actions">
                <x-palette-picker />
                <button type="button" id="themeToggle" class="btn btn-outline-secondary btn-sm" aria-label="Ganti tema terang/gelap" title="Ganti tema">
                    <i class="bi bi-circle-half"></i><span class="d-lg-none ms-2">Ganti tema</span>
                </button>
                @auth
                    <x-user-menu show-dashboard />
                @else
                    <a class="btn btn-lentera btn-sm" href="{{ route('login') }}"><i class="bi bi-box-arrow-in-right me-1"></i>Masuk</a>
                @endauth
                </div>
            </div>
        </div>
    </div>
</nav>

<main class="flex-grow-1">
    @if (session('error'))
        <div class="container-fluid px-lg-5 pt-3"><div class="alert alert-warning mb-0">{{ session('error') }}</div></div>
    @endif
    @if (session('success'))
        <div class="container-fluid px-lg-5 pt-3"><div class="alert alert-success mb-0">{{ session('success') }}</div></div>
    @endif
    @yield('content')
</main>

<footer class="border-top py-4 mt-5">
    <div class="container-fluid px-lg-5 small text-body-secondary d-flex flex-wrap justify-content-between gap-2">
        <span>&copy; {{ date('Y') }} Biro P2M Universitas Widyatama</span>
        @if (request()->routeIs('maestro.*'))
            <span>MAESTRO: Mapping Academic Expertise, Scholar Track-record &amp; Research Output</span>
        @else
            <span>LENTERA: Layanan Eksplorasi Penelitian, Teknologi &amp; Pengabdian</span>
        @endif
    </div>
</footer>

<script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<script>
    document.getElementById('themeToggle').addEventListener('click', function () {
        var root = document.documentElement;
        var next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
        root.setAttribute('data-bs-theme', next);
        try { localStorage.setItem('lentera-theme', next); } catch (e) {}
    });
</script>
</body>
</html>
