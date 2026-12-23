@php
    $hero = \App\Support\CoverImage::hero('teknik');
    $num = fn ($number): string => \App\Support\LocalNumber::format($number);
    $browse = [
        ['route' => route('lentera.index'), 'icon' => 'journal-bookmark', 'accent' => 'brand', 'title' => __('Katalog LENTERA'), 'count' => $stats['articles'], 'text' => __('Layanan Eksplorasi Penelitian, Teknologi & Pengabdian: cari karya penelitian dan pengabdian yang dikelola Biro P2M.')],
        ['route' => route('maestro.index'), 'icon' => 'people', 'accent' => 'accent', 'title' => __('Dosen MAESTRO'), 'count' => $stats['lecturers'], 'text' => __('Mapping Academic Expertise, Scholar Track-record & Research Output: cari dosen, jaringan kolaborasi, dan rekan riset.')],
        ['route' => route('lentera.index', ['type' => 'RESEARCH']), 'icon' => 'search', 'accent' => 'brand', 'title' => \App\Enums\WorkType::Research->label(), 'count' => $stats['research'], 'text' => __('Publikasi dan hasil penelitian di katalog.')],
        ['route' => route('lentera.index', ['type' => 'PKM']), 'icon' => 'heart-pulse', 'accent' => 'accent', 'title' => __('Pengabdian (PkM)'), 'count' => $stats['pkm'], 'text' => __('Kegiatan pengabdian kepada masyarakat di katalog.')],
    ];
@endphp
@extends('layouts.public')

@section('title', __('Beranda'))

@push('head')
    <link href="{{ asset('css/maestro.css') }}" rel="stylesheet">
@endpush

@section('content')
<section class="hero hero-landing text-white" style="background-image: url('{{ asset($hero['src']) }}'); background-position: {{ $hero['position'] }};">
    <div class="hero-inner container-fluid px-3 px-lg-5 text-center">
        <h1 class="display-6 fw-bold mb-2">{{ __('Jelajahi riset Universitas Widyatama') }}</h1>
        <p class="lead mb-4">{{ __('Temukan karya, dosen, dan rekan kolaborasi dalam satu tempat.') }}</p>
        <form action="{{ route('lentera.index') }}" method="GET" role="search" class="hero-search mx-auto">
            <label for="q" class="visually-hidden">{{ __('Kata kunci') }}</label>
            <div class="input-group input-group-lg">
                <input type="search" id="q" name="q" class="form-control" placeholder="{{ __('Cari judul karya atau nama dosen') }}" maxlength="100">
                <button type="submit" class="btn btn-lentera" formaction="{{ route('lentera.index') }}"><i class="bi bi-journal-bookmark me-1"></i>{{ __('Cari karya') }}</button>
                <button type="submit" class="btn btn-lentera" formaction="{{ route('maestro.index') }}"><i class="bi bi-mortarboard me-1"></i>{{ __('Cari dosen') }}</button>
            </div>
        </form>
    </div>
</section>

<section class="container-fluid px-3 px-lg-5 py-5 landing-section">
    <h2 class="h4 text-center mb-4">{{ __('Telusuri berdasarkan kategori') }}</h2>
    <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3">
        @foreach ($browse as $item)
            <div class="col">
                <a href="{{ $item['route'] }}" class="card h-100 browse-card browse-{{ $item['accent'] }} text-decoration-none text-body">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <span class="browse-icon" aria-hidden="true"><i class="bi bi-{{ $item['icon'] }}"></i></span>
                            <span class="browse-count">{{ $num($item['count']) }}</span>
                        </div>
                        <h3 class="h6 mb-1">{{ $item['title'] }}</h3>
                        <p class="small text-body-secondary mb-0">{{ $item['text'] }}</p>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    @if ($stats['works'] > 0)
        <p class="text-center text-body-secondary small mt-4 mb-0">
            {{ __('Juga tercatat dari SINTA: :works karya dosen, termasuk :hki HKI dan :books buku.', ['works' => $num($stats['works']), 'hki' => $num($stats['hki']), 'books' => $num($stats['books'])]) }}
            <a href="{{ route('maestro.index') }}">{{ __('Lihat di profil dosen') }}</a>
        </p>
    @endif
</section>

<section class="border-top">
    <div class="container-fluid px-3 px-lg-5 py-5 landing-section">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <div>
                <h2 class="h4 mb-1">{{ __('Sedang banyak dilihat') }}</h2>
                <p class="text-body-secondary mb-0">{{ __('Karya dan bidang yang paling sering dikunjungi dalam :days hari terakhir.', ['days' => $popularDays]) }}</p>
            </div>
            <ul class="nav nav-pills home-tabs" role="tablist">
                @foreach ($popular as $key => $tab)
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link @if ($loop->first) active @endif" id="pop-{{ $key }}-tab" data-bs-toggle="pill" data-bs-target="#pop-{{ $key }}" role="tab" aria-controls="pop-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $tab['label'] }}</button>
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="tab-content">
            @foreach ($popular as $key => $tab)
                @php
                    $facultyTotalViews = $tab['faculties']->sum('views');
                    $facultyMetric = $facultyTotalViews > 0 ? 'views' : 'works';
                    $facultyMax = max(1, (int) $tab['faculties']->max($facultyMetric));
                @endphp
                <div class="tab-pane fade @if ($loop->first) show active @endif" id="pop-{{ $key }}" role="tabpanel" aria-labelledby="pop-{{ $key }}-tab" tabindex="0">
                    <div class="row g-4">
                        <div class="col-12 col-xl-8">
                            @if ($tab['fallback'])
                                <p class="small text-body-secondary">{{ __('Belum ada data kunjungan pada periode ini, jadi yang tampil adalah karya terbaru.') }}</p>
                            @endif
                            <div class="row row-cols-1 row-cols-md-2 row-cols-xxl-3 g-3">
                                @forelse ($tab['works'] as $article)
                                    <div class="col">
                                        <x-article-card :article="$article" :views="$tab['fallback'] ? null : $article->total_views" />
                                    </div>
                                @empty
                                    <div class="col-12 text-body-secondary">{{ __('Belum ada karya di kategori ini.') }}</div>
                                @endforelse
                            </div>
                            <div class="mt-3">
                                <a href="{{ route('lentera.index', array_filter(['type' => $tab['type']])) }}" class="small">{{ __('Lihat semua karya') }} &rarr;</a>
                            </div>
                        </div>

                        <div class="col-12 col-xl-4">
                            <div class="card h-100">
                                <div class="card-body">
                                    <h3 class="h6 mb-1">{{ __('Klasifikasi per fakultas') }}</h3>
                                    <p class="small text-body-secondary">
                                        @if ($facultyMetric === 'views')
                                            {{ __('Urut menurut kunjungan :days hari terakhir.', ['days' => $popularDays]) }}
                                        @else
                                            {{ __('Belum ada data kunjungan, jadi urut menurut jumlah karya.') }}
                                        @endif
                                    </p>
                                    @forelse ($tab['faculties'] as $faculty)
                                        <a href="{{ route('lentera.index', array_filter(['faculty_id' => $faculty->id, 'type' => $tab['type']])) }}" class="d-block text-decoration-none text-body mb-3">
                                            <div class="d-flex justify-content-between gap-2 small">
                                                <span class="fw-semibold text-truncate" title="{{ $faculty->name }}">{{ $faculty->name }}</span>
                                                <span class="text-body-secondary flex-shrink-0">{{ \App\Support\LocalNumber::choice(':count karya', $faculty->works) }} &middot; {{ __(':count dilihat', ['count' => $num($faculty->views)]) }}</span>
                                            </div>
                                            <div class="faculty-bar mt-1" role="img" aria-label="{{ __(':faculty: :works karya, :views kali dilihat', ['faculty' => $faculty->name, 'works' => $faculty->works, 'views' => $faculty->views]) }}"><span style="width: {{ round(100 * $faculty->{$facultyMetric} / $facultyMax) }}%"></span></div>
                                        </a>
                                    @empty
                                        <p class="small text-body-secondary mb-0">{{ __('Belum ada karya di kategori ini.') }}</p>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="border-top bg-body-tertiary">
    <div class="container-fluid px-3 px-lg-5 py-5 landing-section">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <div>
                <h2 class="h4 mb-1">{{ __('Dosen unggulan') }}</h2>
                <p class="text-body-secondary mb-0">{{ __('Indeks bersumber dari SINTA. Kunjungan dihitung :days hari terakhir.', ['days' => $popularDays]) }}</p>
            </div>
            <ul class="nav nav-pills home-tabs" role="tablist">
                @foreach ($topLecturers as $key => $tab)
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link @if ($loop->first) active @endif" id="lec-{{ $key }}-tab" data-bs-toggle="pill" data-bs-target="#lec-{{ $key }}" role="tab" aria-controls="lec-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $tab['label'] }}</button>
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="tab-content">
            @foreach ($topLecturers as $key => $tab)
                <div class="tab-pane fade @if ($loop->first) show active @endif" id="lec-{{ $key }}" role="tabpanel" aria-labelledby="lec-{{ $key }}-tab" tabindex="0">
                    <ol class="list-unstyled row row-cols-1 row-cols-lg-2 g-3 mb-0">
                        @forelse ($tab['lecturers'] as $lecturer)
                            <li class="col">
                                <a href="{{ route('maestro.show', $lecturer->slug) }}" class="card rank-row text-decoration-none text-body">
                                    <div class="card-body d-flex align-items-center gap-3">
                                        <span class="rank-no" aria-hidden="true">{{ $loop->iteration }}</span>
                                        <x-lecturer-avatar :lecturer="$lecturer" />
                                        <div class="min-w-0 flex-grow-1">
                                            <div class="fw-semibold text-truncate">{{ $lecturer->full_name }}</div>
                                            <div class="small text-body-secondary text-truncate">
                                                {{ collect([$lecturer->academic_rank, $lecturer->studyProgram?->name])->filter()->implode(' · ') ?: __('Data jabatan dan prodi belum tersedia') }}
                                            </div>
                                            <div class="small text-body-secondary mt-1">
                                                <i class="bi bi-quote me-1"></i>{{ \App\Support\LocalNumber::choice(':count sitasi', $lecturer->scopus_citations) }}
                                                <span class="ms-2"><i class="bi bi-journal-text me-1"></i>{{ \App\Support\LocalNumber::choice(':count karya', $lecturer->works_count) }}</span>
                                            </div>
                                        </div>
                                        <span class="badge badge-highlight flex-shrink-0">
                                            @if ($key === 'views')
                                                {{ __(':count dilihat', ['count' => $num($lecturer->total_views)]) }}
                                            @elseif ($key === 'citations')
                                                {{ \App\Support\LocalNumber::choice(':count sitasi', $lecturer->scopus_citations) }}
                                            @else
                                                H-Index {{ $lecturer->scopus_h_index }}
                                            @endif
                                        </span>
                                    </div>
                                </a>
                            </li>
                        @empty
                            <li class="col-12 text-body-secondary">
                                @if ($key === 'views')
                                    {{ __('Belum ada data kunjungan profil dosen pada periode ini.') }}
                                @else
                                    {{ __('Belum ada data indeks dosen.') }}
                                @endif
                            </li>
                        @endforelse
                    </ol>
                    <div class="mt-3">
                        <a href="{{ $key === 'views' ? route('maestro.index') : route('maestro.index', ['sort' => $key === 'citations' ? 'citations' : 'hindex']) }}" class="small">{{ __('Lihat semua dosen') }} &rarr;</a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="border-top">
    <div class="container-fluid px-3 px-lg-5 py-5 landing-section text-center">
        <h2 class="h4 mb-2">{{ __('Riset untuk Tujuan Pembangunan Berkelanjutan') }}</h2>
        <p class="text-body-secondary mb-4">{{ __('Pilih salah satu tujuan untuk melihat karya yang mendukungnya.') }}</p>
        <div class="sdg-grid mx-auto">
            @foreach ($sdgs as $sdg)
                @php
                    $image = asset(sprintf('images/sdg/sdg-%02d.png', $sdg->number));
                    $sdgName = __($sdg->name);
                @endphp
                @if ($sdg->works_count > 0)
                    <a href="{{ route('lentera.index', ['sdg' => $sdg->number]) }}" title="SDG {{ $sdg->number }}: {{ $sdgName }} ({{ \App\Support\LocalNumber::choice(':count karya', $sdg->works_count) }})">
                        <img src="{{ $image }}" alt="SDG {{ $sdg->number }}: {{ $sdgName }}" loading="lazy">
                    </a>
                @else
                    <span class="is-empty" title="SDG {{ $sdg->number }}: {{ $sdgName }} ({{ __('belum ada karya') }})">
                        <img src="{{ $image }}" alt="SDG {{ $sdg->number }}: {{ $sdgName }}, {{ __('belum ada karya') }}" loading="lazy">
                    </span>
                @endif
            @endforeach
        </div>
    </div>
</section>

<section class="border-top bg-body-tertiary" aria-labelledby="site-visits-title">
    <div class="container-fluid px-3 px-lg-5 py-5 landing-section">
        <h2 class="h4 text-center mb-1" id="site-visits-title">{{ __('Statistik kunjungan') }}</h2>
        <p class="text-center text-body-secondary mb-4">
            {{ __('Jumlah kunjungan ke situs LENTERA & MAESTRO.') }}
            @if ($siteVisits['since'])
                {{ __('Dihitung sejak :date.', ['date' => $siteVisits['since']->translatedFormat('j F Y')]) }}
            @endif
        </p>
        <div class="row row-cols-1 row-cols-sm-3 g-3 mx-auto visit-stats">
            @foreach ([
                ['key' => 'today', 'label' => __('Hari ini'), 'icon' => 'calendar-day', 'accent' => 'brand'],
                ['key' => 'month', 'label' => __('Bulan ini'), 'icon' => 'calendar3', 'accent' => 'accent'],
                ['key' => 'total', 'label' => __('Total'), 'icon' => 'people', 'accent' => 'brand'],
            ] as $item)
                <div class="col">
                    <div class="card h-100 browse-{{ $item['accent'] }}">
                        <div class="card-body d-flex align-items-center gap-3">
                            <span class="browse-icon" aria-hidden="true"><i class="bi bi-{{ $item['icon'] }}"></i></span>
                            <div>
                                <div class="browse-count">{{ $num($siteVisits[$item['key']]) }}</div>
                                <div class="small text-body-secondary mt-1">{{ $item['label'] }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endsection
