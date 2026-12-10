@extends('layouts.public')

@section('title', 'MAESTRO')

@push('head')
    <link href="{{ asset('css/maestro.css') }}" rel="stylesheet">
@endpush

@php
    $f = $filters;
    $fmt = fn ($number): string => \App\Support\LocalNumber::format($number);
    $sortLabels = ['hindex' => __('H-Index Scopus'), 'citations' => __('Sitasi Scopus'), 'score' => __('Skor SINTA'), 'works' => __('Jumlah karya'), 'name' => __('Nama A-Z')];
    $url = fn (array $override = []): string => route('maestro.index', array_filter(array_merge($f, $override), fn ($value): bool => filled($value)));

    // Filter yang sedang aktif, masing-masing dengan tautan untuk melepasnya.
    $activeFilters = [];
    if (filled($f['q'] ?? null)) {
        $activeFilters[] = [__('Nama: :value', ['value' => $f['q']]), $url(['q' => null])];
    }
    if (filled($f['study_program_id'] ?? null)) {
        $activeFilters[] = [__('Prodi: :value', ['value' => $studyPrograms->flatten()->firstWhere('id', (int) $f['study_program_id'])?->name ?? $f['study_program_id']]), $url(['study_program_id' => null])];
    }
    $hasFilters = $activeFilters !== [];

    $summary = [
        ['kind-wos', 'bi-person-badge', __('Dosen'), $overview['lecturers']],
        ['kind-scopus', 'bi-journal-check', __('Dokumen Scopus'), $overview['scopus_docs']],
        ['kind-scopus', 'bi-quote', __('Sitasi Scopus'), $overview['scopus_citations']],
        ['kind-scopus', 'bi-graph-up-arrow', __('H-index tertinggi'), $overview['top_h_index']],
    ];
@endphp

@section('content')
<div class="container-fluid px-lg-5 py-4 pf rmx">
    <section class="rmx-hero" aria-labelledby="maestro-title">
        <span class="rmx-hero-icon" aria-hidden="true"><i class="bi bi-mortarboard"></i></span>
        <div class="flex-grow-1">
            <h1 id="maestro-title" class="rmx-title">MAESTRO</h1>
            <p class="rmx-lead mb-0"><b>MAESTRO</b> (Mapping Academic Expertise, Scholar Track-record &amp; Research Output) {{ __('adalah tempat mencari dan menelusuri dosen Universitas Widyatama beserta indeks, karya, dan jaringan kolaborasinya. Data indeks bersumber dari SINTA.') }}</p>
        </div>
        <a href="{{ route('riset-match') }}" class="btn btn-light btn-sm rmx-hero-action"><i class="bi bi-people me-1"></i>{{ __('Cari mitra lewat Riset Match') }}</a>
    </section>

    <ol class="rmx-steps" aria-label="{{ __('Cara menelusuri dosen') }}">
        <li><span class="rmx-step-no">1</span><span><b>{{ __('Lihat ringkasan') }}</b> {{ __('jumlah dosen dan indeks sitasi universitas.') }}</span></li>
        <li><span class="rmx-step-no">2</span><span><b>{{ __('Cari nama') }}</b> {{ __('atau saring menurut program studi, lalu urutkan.') }}</span></li>
        <li><span class="rmx-step-no">3</span><span><b>{{ __('Buka kartu dosen') }}</b> {{ __('untuk melihat profil, karya, dan rekan kolaborasinya.') }}</span></li>
    </ol>

    @if ($errors->any())
        <div class="alert alert-warning py-2 mt-3 mb-0">{{ __('Beberapa filter tidak valid dan diabaikan:') }} {{ implode(' ', $errors->all()) }}</div>
    @endif

    @if ($overview['lecturers'] === 0)
        <div class="card rm-card">
            <div class="card-body p-4 text-center text-body-secondary py-5">
                <i class="bi bi-person-x fs-1"></i>
                <p class="mt-2 mb-0">{{ __('Belum ada profil dosen yang ditampilkan.') }}</p>
            </div>
        </div>
    @else
        <div class="row row-cols-2 row-cols-lg-4 g-3 mt-0">
            @foreach ($summary as [$kind, $icon, $label, $value])
                <div class="col">
                    <div class="card pf-count pf-count-static {{ $kind }} h-100">
                        <div class="card-body">
                            <div class="pf-count-head"><span class="pf-count-icon"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>{{ $label }}</div>
                            <div class="pf-count-number">{{ $fmt($value) }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @if ($publicationStats['years'] !== [])
            <div class="card rm-card">
                <div class="card-body p-4">
                    <details class="rm-details" id="publication-stats">
                        <summary>{{ __('Publikasi Universitas Widyatama per tahun') }}</summary>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle w-auto mb-2">
                                <thead>
                                    <tr>
                                        <th scope="col">{{ __('Tahun') }}</th>
                                        @foreach (\App\Models\PublicationStat::SOURCES as $source => $label)
                                            @if (isset($publicationStats['rows'][$source]))<th scope="col" class="text-end">{{ $label }}</th>@endif
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($publicationStats['years'] as $year)
                                        <tr>
                                            <th scope="row">{{ $year }}</th>
                                            @foreach (\App\Models\PublicationStat::SOURCES as $source => $label)
                                                @if (isset($publicationStats['rows'][$source]))
                                                    @php
                                                        $cell = $publicationStats['rows'][$source][$year] ?? null;
                                                    @endphp
                                                    <td class="text-end">{{ $cell ? $fmt($cell['documents']) : '-' }}@if ($cell) <span class="text-body-secondary small">({{ \App\Support\LocalNumber::choice(':count sitasi', $cell['citations']) }})</span>@endif</td>
                                                @endif
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="small text-body-secondary mb-0">{{ __('Jumlah judul unik per tahun terbit. Bersumber dari SINTA.') }} @if ($publicationStats['updated']) {{ __('Diperbarui :date.', ['date' => \Carbon\Carbon::parse($publicationStats['updated'])->translatedFormat('j F Y')]) }} @endif {{ __('Google Scholar memuat karya yang sama untuk beberapa dosen, jadi dihitung per judul.') }}</p>
                    </details>
                </div>
            </div>
        @endif

        <div class="card rm-card">
            <div class="card-body p-4">
                <div class="rm-grid">
                    {{-- Filter --}}
                    <form method="GET" action="{{ route('maestro.index') }}" class="rm-controls">
                        <div>
                            <label class="rm-label" for="q">{{ __('Nama dosen') }}</label>
                            <input type="search" id="q" name="q" class="form-control form-control-sm" value="{{ $f['q'] ?? '' }}" maxlength="100" placeholder="{{ __('Ketik nama dosen') }}" autocomplete="off">
                        </div>
                        <div>
                            <label class="rm-label" for="study_program_id">{{ __('Program studi') }}</label>
                            <select id="study_program_id" name="study_program_id" class="form-select form-select-sm">
                                <option value="">{{ __('Semua program studi') }}</option>
                                @foreach ($studyPrograms as $facultyName => $programs)
                                    <optgroup label="{{ $facultyName }}">
                                        @foreach ($programs as $program)
                                            <option value="{{ $program->id }}" @selected((string) ($f['study_program_id'] ?? '') === (string) $program->id)>{{ $program->name }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="rm-label" for="sort">{{ __('Urutkan') }}</label>
                            <select id="sort" name="sort" class="form-select form-select-sm">
                                @foreach ($sortLabels as $key => $label)
                                    <option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <button type="submit" class="btn btn-lentera btn-sm flex-grow-1"><i class="bi bi-search me-1"></i>{{ __('Terapkan') }}</button>
                            <a href="{{ route('maestro.index') }}" class="btn btn-link btn-sm p-0 text-body-secondary">{{ __('Atur ulang') }}</a>
                        </div>
                    </form>

                    {{-- Hasil --}}
                    <div class="rm-results">
                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2">
                            <h2 class="h6 fw-bold mb-0">{{ __('Daftar dosen') }}</h2>
                            <span class="small text-body-secondary">
                                @if ($lecturers->total() > 0)
                                    {{ __('Menampilkan :from–:to dari :total dosen', ['from' => $fmt($lecturers->firstItem()), 'to' => $fmt($lecturers->lastItem()), 'total' => $fmt($lecturers->total())]) }}
                                @else
                                    {{ __('0 dosen ditemukan') }}
                                @endif
                                @if ($hasFilters)
                                    ({{ __('total :count', ['count' => $fmt($overview['lecturers'])]) }})
                                @endif
                            </span>
                        </div>

                        @if ($hasFilters)
                            <div class="rm-chips">
                                @foreach ($activeFilters as [$label, $removeUrl])
                                    <a href="{{ $removeUrl }}" class="rm-tag prev text-decoration-none" title="{{ __('Lepas filter') }}">{{ $label }} <i class="bi bi-x-lg ms-1"></i></a>
                                @endforeach
                            </div>
                        @endif

                        @if ($lecturers->isEmpty())
                            <div class="rm-empty">
                                <strong>{{ __('Tidak ada dosen yang cocok.') }}</strong>
                                {{ __('Coba ubah atau kurangi filter, atau') }} <a href="{{ route('maestro.index') }}">{{ __('tampilkan semua dosen') }}</a>.
                            </div>
                        @else
                            <div class="row row-cols-1 row-cols-md-2 row-cols-xxl-3 g-3">
                                @foreach ($lecturers as $lecturer)
                                    <div class="col"><x-lecturer-card :lecturer="$lecturer" /></div>
                                @endforeach
                            </div>
                        @endif

                        @if ($lecturers->hasPages())
                            <div class="mt-2">{{ $lecturers->links('pagination::bootstrap-5') }}</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
