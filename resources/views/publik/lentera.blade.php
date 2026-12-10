@extends('layouts.public')

@section('title', 'LENTERA')

@push('head')
    <link href="{{ asset('css/maestro.css') }}" rel="stylesheet">
@endpush

@php
    $f = $filters;
    $num = fn ($number): string => \App\Support\LocalNumber::format($number);
    $sel = fn (string $key, $value): bool => (string) ($f[$key] ?? '') === (string) $value;
    $url = fn (array $override = []): string => route('lentera.index', array_filter(array_merge($f, $override), fn ($value): bool => filled($value)));
    $currentSort = $f['sort'] ?? 'latest';
    $typeLabels = ['RESEARCH' => \App\Enums\WorkType::Research->label(), 'PKM' => \App\Enums\WorkType::Pkm->label()];
    $typeIcons = ['RESEARCH' => 'bi-journal-text', 'PKM' => 'bi-people'];
    $sortLabels = [
        'latest' => __('Data terbaru'), 'oldest' => __('Data terlama'), 'year_desc' => __('Tahun, terbaru'), 'year_asc' => __('Tahun, terlama'),
        'title_asc' => __('Judul A–Z'), 'title_desc' => __('Judul Z–A'), 'downloads' => __('Paling banyak diunduh'),
    ];

    // Filter yang sedang aktif, masing-masing dengan tautan untuk melepasnya.
    $activeFilters = [];
    if (filled($f['q'] ?? null)) {
        $activeFilters[] = [__('Kata kunci: :value', ['value' => $f['q']]), $url(['q' => null])];
    }
    if (filled($f['type'] ?? null)) {
        $activeFilters[] = [__('Jenis: :value', ['value' => $typeLabels[$f['type']] ?? $f['type']]), $url(['type' => null])];
    }
    if (filled($f['faculty_id'] ?? null)) {
        $activeFilters[] = [__('Fakultas: :value', ['value' => $faculties->firstWhere('id', (int) $f['faculty_id'])?->name ?? $f['faculty_id']]), $url(['faculty_id' => null])];
    }
    if (filled($f['study_program_id'] ?? null)) {
        $activeFilters[] = [__('Prodi: :value', ['value' => $studyPrograms->flatten()->firstWhere('id', (int) $f['study_program_id'])?->name ?? $f['study_program_id']]), $url(['study_program_id' => null])];
    }
    if (filled($f['year'] ?? null)) {
        $activeFilters[] = [__('Tahun: :value', ['value' => $f['year']]), $url(['year' => null])];
    }
    if (filled($f['sdg'] ?? null)) {
        $activeSdg = $sdgs->firstWhere('number', (int) $f['sdg']);
        $activeFilters[] = ['SDG '.$f['sdg'].($activeSdg ? ': '.__($activeSdg->short_name) : ''), $url(['sdg' => null])];
    }
    if (filled($f['roadmap_topic_id'] ?? null)) {
        $activeTopic = $topics->firstWhere('id', (int) $f['roadmap_topic_id']);
        $activeFilters[] = ['Roadmap: '.($activeTopic ? $activeTopic->year.' '.$activeTopic->code : $f['roadmap_topic_id']), $url(['roadmap_topic_id' => null])];
    }
    $topicGroups = $topics->groupBy(fn ($topic) => $topic->type->value);
    $hasFilters = $activeFilters !== [];
@endphp

@section('content')
<div class="container-fluid px-lg-5 py-4 pf rmx">
    <section class="rmx-hero" aria-labelledby="lentera-title">
        <span class="rmx-hero-icon" aria-hidden="true"><i class="bi bi-journal-bookmark"></i></span>
        <div class="flex-grow-1">
            <h1 id="lentera-title" class="rmx-title">LENTERA</h1>
            <p class="rmx-lead mb-0"><b>LENTERA</b> ({{ __('Layanan Eksplorasi Penelitian, Teknologi & Pengabdian') }}) {{ __('adalah tempat mencari dan memeriksa seluruh karya penelitian dan pengabdian kepada masyarakat Universitas Widyatama: cari, saring, urutkan, lalu buka rinciannya.') }}</p>
        </div>
    </section>

    <ol class="rmx-steps" aria-label="{{ __('Cara memeriksa data') }}">
        <li><span class="rmx-step-no">1</span><span><b>{{ __('Lihat ringkasan') }}</b> {{ __('jumlah karya per jenis, tahun, dan fakultas.') }}</span></li>
        <li><span class="rmx-step-no">2</span><span><b>{{ __('Cari dan saring') }}</b> {{ __('menurut kata kunci (judul, penulis), jenis, tahun, fakultas, prodi, SDG, atau topik roadmap.') }}</span></li>
        <li><span class="rmx-step-no">3</span><span><b>{{ __('Urutkan dan telusuri') }}</b> {{ __('kartu karya, lalu buka rincian tiap karya.') }}</span></li>
    </ol>

    @if ($invalidFilters)
        <div class="alert alert-warning py-2 mt-3 mb-0">{{ __('Sebagian filter pada tautan tidak valid dan diabaikan.') }}</div>
    @endif

    @if ($overview['total'] === 0)
        <div class="card rm-card">
            <div class="card-body p-4 text-center text-body-secondary py-5">
                <i class="bi bi-journal-x fs-1"></i>
                <p class="mt-2 mb-0">{{ __('Belum ada karya terbit.') }}</p>
            </div>
        </div>
    @else
        {{-- Ringkasan seluruh isi katalog; kartu jumlah juga menjadi pintasan filter. --}}
        <div class="row row-cols-2 row-cols-lg-4 g-3 mt-0">
            <div class="col">
                <a href="{{ route('lentera.index') }}" class="card pf-count kind-wos h-100 text-decoration-none text-body @if (! $hasFilters) is-active @endif">
                    <div class="card-body">
                        <div class="pf-count-head"><span class="pf-count-icon"><i class="bi bi-collection" aria-hidden="true"></i></span>{{ __('Total karya') }}</div>
                        <div class="pf-count-number">{{ $num($overview['total']) }}</div>
                    </div>
                </a>
            </div>
            @foreach ($typeLabels as $typeValue => $typeLabel)
                <div class="col">
                    <a href="{{ $url(['type' => $typeValue]) }}" class="card pf-count kind-{{ strtolower($typeValue) }} h-100 text-decoration-none text-body @if ($sel('type', $typeValue)) is-active @endif">
                        <div class="card-body">
                            <div class="pf-count-head"><span class="pf-count-icon"><i class="bi {{ $typeIcons[$typeValue] }}" aria-hidden="true"></i></span>{{ $typeLabel }}</div>
                            <div class="pf-count-number">{{ $num($overview['by_type'][$typeValue] ?? 0) }}</div>
                        </div>
                    </a>
                </div>
            @endforeach
            <div class="col">
                <div class="card pf-count kind-scopus h-100">
                    <div class="card-body">
                        <div class="pf-count-head"><span class="pf-count-icon"><i class="bi bi-calendar3" aria-hidden="true"></i></span>{{ __('Rentang tahun') }}</div>
                        <div class="pf-count-number">
                            @if ($overview['first_year'] === $overview['last_year'])
                                {{ $overview['last_year'] }}
                            @else
                                {{ $overview['first_year'] }}&ndash;{{ $overview['last_year'] }}
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card rm-card">
            <div class="card-body p-4">
                <button class="btn btn-outline-secondary w-100 d-lg-none mb-3" type="button" data-bs-toggle="collapse" data-bs-target="#filterPanel" aria-expanded="false" aria-controls="filterPanel">
                    <i class="bi bi-funnel me-1"></i>{{ __('Cari & filter') }}
                    @if ($hasFilters)
                        <span class="badge text-bg-secondary ms-1">{{ count($activeFilters) }}</span>
                    @endif
                </button>

                <div class="rm-grid">
                    {{-- Pencarian dan filter --}}
                    <form id="filterPanel" action="{{ route('lentera.index') }}" method="GET" class="rm-controls collapse d-lg-flex">
                        @if (filled($f['faculty_id'] ?? null))
                            <input type="hidden" name="faculty_id" value="{{ $f['faculty_id'] }}">
                        @endif
                        <div>
                            <label class="rm-label" for="q">{{ __('Kata kunci') }}</label>
                            <input type="search" id="q" name="q" class="form-control form-control-sm" value="{{ $f['q'] ?? '' }}" maxlength="100" placeholder="{{ __('Judul, penulis, kata kunci') }}" autocomplete="off">
                        </div>
                        @if ($overview['faculties']->isNotEmpty())
                            <div>
                                <div class="rm-label">{{ __('Fakultas') }} <em>{{ __(':count fakultas', ['count' => $overview['faculties']->count()]) }}</em></div>
                                <div class="rm-chips">
                                    @foreach ($overview['faculties'] as $faculty)
                                        @php
                                            $facultyActive = $sel('faculty_id', $faculty->id);
                                        @endphp
                                        <a class="rm-chip text-decoration-none @if ($facultyActive) is-active @endif" href="{{ $url(['faculty_id' => $facultyActive ? null : $faculty->id, 'study_program_id' => null]) }}" @if ($facultyActive) aria-current="true" @endif>
                                            {{ $faculty->name }} <span class="opacity-75">&middot; {{ $faculty->works }}</span>
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="rm-label" for="type">{{ __('Jenis karya') }}</label>
                                <select id="type" name="type" class="form-select form-select-sm">
                                    <option value="">{{ __('Semua jenis') }}</option>
                                    @foreach ($typeLabels as $typeValue => $typeLabel)
                                        <option value="{{ $typeValue }}" @selected($sel('type', $typeValue))>{{ $typeLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="rm-label" for="year">{{ __('Tahun') }}</label>
                                <select id="year" name="year" class="form-select form-select-sm">
                                    <option value="">{{ __('Semua tahun') }}</option>
                                    @foreach ($years as $year)
                                        <option value="{{ $year }}" @selected($sel('year', $year))>{{ $year }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="rm-label" for="study_program_id">{{ __('Program studi') }}</label>
                                <select id="study_program_id" name="study_program_id" class="form-select form-select-sm">
                                    <option value="">{{ __('Semua program studi') }}</option>
                                    @foreach ($studyPrograms as $facultyName => $programs)
                                        <optgroup label="{{ $facultyName }}">
                                            @foreach ($programs as $program)
                                                <option value="{{ $program->id }}" @selected($sel('study_program_id', $program->id))>{{ $program->name }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="rm-label" for="sdg">SDG</label>
                                <select id="sdg" name="sdg" class="form-select form-select-sm">
                                    <option value="">{{ __('Semua SDG') }}</option>
                                    @foreach ($sdgs as $sdg)
                                        <option value="{{ $sdg->number }}" @selected($sel('sdg', $sdg->number))>{{ $sdg->number }}. {{ __($sdg->short_name) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="rm-label" for="roadmap_topic_id">{{ __('Topik roadmap') }}</label>
                                <select id="roadmap_topic_id" name="roadmap_topic_id" class="form-select form-select-sm">
                                    <option value="">{{ __('Semua topik') }}</option>
                                    @foreach ($topicGroups as $group)
                                        <optgroup label="{{ $group->first()->type->label() }}">
                                            @foreach ($group as $topic)
                                                <option value="{{ $topic->id }}" @selected($sel('roadmap_topic_id', $topic->id))>{{ $topic->year }} {{ $topic->code }}: {{ \Illuminate\Support\Str::limit($topic->title, 55) }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-7">
                                <label class="rm-label" for="sort">{{ __('Urutkan') }}</label>
                                <select id="sort" name="sort" class="form-select form-select-sm">
                                    @foreach ($sortLabels as $sortValue => $sortLabel)
                                        <option value="{{ $sortValue }}" @selected($currentSort === $sortValue)>{{ $sortLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-5">
                                <label class="rm-label" for="per_page">{{ __('Per halaman') }}</label>
                                <select id="per_page" name="per_page" class="form-select form-select-sm">
                                    @foreach ($perPageOptions as $option)
                                        <option value="{{ $option }}" @selected((int) ($f['per_page'] ?? $perPageOptions[0]) === $option)>{{ $option }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <button type="submit" class="btn btn-lentera btn-sm flex-grow-1"><i class="bi bi-search me-1"></i>{{ __('Terapkan') }}</button>
                            <a href="{{ route('lentera.index') }}" class="btn btn-link btn-sm p-0 text-body-secondary">{{ __('Atur ulang') }}</a>
                        </div>
                        @if ($overview['without_program'] > 0)
                            <p class="small text-body-secondary mb-0"><i class="bi bi-info-circle me-1"></i>{{ __(':count karya belum terhubung ke program studi, sehingga tidak terhitung pada jumlah per fakultas.', ['count' => $overview['without_program']]) }}</p>
                        @endif
                    </form>

                    {{-- Hasil --}}
                    <div class="rm-results">
                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2">
                            <h2 class="h6 fw-bold mb-0">{{ __('Daftar karya') }}</h2>
                            <span class="small text-body-secondary">
                                @if ($works->total() > 0)
                                    {{ __('Menampilkan :from–:to dari :total karya', ['from' => $num($works->firstItem()), 'to' => $num($works->lastItem()), 'total' => $num($works->total())]) }}
                                @else
                                    {{ __('0 karya ditemukan') }}
                                @endif
                                @if ($hasFilters)
                                    ({{ __('total katalog :count', ['count' => $num($overview['total'])]) }})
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

                        @if ($works->isEmpty())
                            <div class="rm-empty">
                                <strong>{{ __('Tidak ada karya yang cocok.') }}</strong>
                                {{ __('Coba ubah atau kurangi filter, atau') }} <a href="{{ route('lentera.index') }}">{{ __('tampilkan semua karya') }}</a>.
                            </div>
                        @else
                            <div class="row row-cols-1 row-cols-md-2 row-cols-xxl-3 g-3">
                                @foreach ($works as $work)
                                    <div class="col"><x-article-card :article="$work" /></div>
                                @endforeach
                            </div>
                        @endif

                        @if ($works->hasPages())
                            <div class="mt-2">{{ $works->links('pagination::bootstrap-5') }}</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
