@php
    $menuGroups = [
        'Admin P2M' => [
            ['route' => 'admin.dashboard', 'icon' => 'speedometer2', 'label' => 'Dasbor', 'match' => ['admin.dashboard']],
            ['route' => 'admin.articles.index', 'icon' => 'journal-text', 'label' => 'Karya', 'match' => ['admin.articles.index', 'admin.articles.edit']],
            ['route' => 'admin.articles.create', 'icon' => 'plus-circle', 'label' => 'Tambah karya', 'match' => ['admin.articles.create']],
            ['route' => 'admin.book-hki.index', 'icon' => 'book', 'label' => 'Buku & HKI', 'match' => ['admin.book-hki.*']],
            ['route' => 'admin.publication-stats.index', 'icon' => 'bar-chart', 'label' => 'Statistik publikasi', 'match' => ['admin.publication-stats.*']],
            ['route' => 'admin.import.index', 'icon' => 'file-earmark-spreadsheet', 'label' => 'Impor massal', 'match' => ['admin.import.*']],
        ],
        'Data master' => [
            ['route' => 'admin.authors.index', 'icon' => 'people', 'label' => 'Penulis', 'match' => ['admin.authors.*']],
            ['route' => 'admin.faculties.index', 'icon' => 'building', 'label' => 'Fakultas', 'match' => ['admin.faculties.*']],
            ['route' => 'admin.programs.index', 'icon' => 'mortarboard', 'label' => 'Program studi', 'match' => ['admin.programs.*']],
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="id" data-bs-theme="dark" data-palette="duo">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title', 'Dasbor') | LENTERA &amp; MAESTRO</title>
    <x-theme-head />
    <link href="{{ asset('css/admin.css') }}" rel="stylesheet">
    @stack('head')
</head>
<body>
<nav class="navbar bg-body border-bottom sticky-top site-navbar" aria-label="Navigasi admin">
    <div class="container-fluid">
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuSamping" aria-controls="menuSamping" aria-label="Buka menu">
                <i class="bi bi-list"></i>
            </button>
            <a class="navbar-brand d-flex align-items-center gap-2 me-0" href="{{ route('admin.dashboard') }}">
                <x-brand compact />
            </a>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('home') }}" title="Situs publik" aria-label="Situs publik"><i class="bi bi-globe2"></i><span class="d-none d-md-inline ms-1">Situs publik</span></a>
            <x-palette-picker />
            <button type="button" id="themeToggle" class="btn btn-outline-secondary btn-sm" aria-label="Ganti tema terang/gelap" title="Ganti tema"><i class="bi bi-circle-half"></i></button>
            <x-user-menu />
        </div>
    </div>
</nav>

<div class="container-fluid">
    <div class="row">
        <div class="offcanvas-lg offcanvas-start col-lg-2 border-end p-0 bg-body admin-sidebar-sticky" tabindex="-1" id="menuSamping" aria-labelledby="menuSampingLabel">
            <div class="offcanvas-header d-lg-none">
                <h5 class="offcanvas-title" id="menuSampingLabel">Menu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#menuSamping" aria-label="Tutup"></button>
            </div>
            <div class="offcanvas-body d-block p-3">
                @foreach ($menuGroups as $heading => $items)
                    <p class="side-heading @if (! $loop->first) mt-4 @endif">{{ $heading }}</p>
                    <ul class="nav nav-pills flex-column gap-1 side-menu">
                        @foreach ($items as $item)
                            <li class="nav-item">
                                <a class="nav-link @if (request()->routeIs(...$item['match'])) active @endif" href="{{ route($item['route']) }}">
                                    <i class="bi bi-{{ $item['icon'] }} me-2"></i>{{ $item['label'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endforeach
            </div>
        </div>

        <main class="col-lg-10 px-lg-4 py-4 admin-main">
            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show d-flex align-items-start gap-2" role="alert"><i class="bi bi-check-circle-fill mt-1" aria-hidden="true"></i><div>{{ session('success') }}</div><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>
            @endif
            @if (session('error'))
                <div class="alert alert-warning alert-dismissible fade show d-flex align-items-start gap-2" role="alert"><i class="bi bi-exclamation-triangle-fill mt-1" aria-hidden="true"></i><div>{{ session('error') }}</div><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>
            @endif
            @yield('content')
        </main>
    </div>
</div>

<script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<script>
    document.getElementById('themeToggle').addEventListener('click', function () {
        var root = document.documentElement;
        var next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
        root.setAttribute('data-bs-theme', next);
        try { localStorage.setItem('lentera-theme', next); } catch (e) {}
    });
</script>
@stack('scripts')
</body>
</html>
