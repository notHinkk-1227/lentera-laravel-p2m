@extends('layouts.public')

@section('title', 'Pencarian')

@php
    $f = $filters;
    $sel = fn (string $key, $value): bool => (string) ($f[$key] ?? '') === (string) $value;
    $url = fn (array $override = []): string => route('search', array_filter(array_merge($f, $override), fn ($value): bool => filled($value)));
    $topicGroups = $topics->groupBy(fn ($t) => $t->type->value);
    $typeLabels = ['RESEARCH' => 'Penelitian', 'PKM' => 'PkM'];

    // Filter yang sedang aktif, masing-masing dengan tautan untuk melepasnya.
    $activeFilters = [];
    if (filled($f['q'] ?? null)) {
        $activeFilters[] = ['Kata kunci: '.$f['q'], $url(['q' => null])];
    }
    if (filled($f['faculty_id'] ?? null)) {
        $activeFilters[] = ['Fakultas: '.($faculties->firstWhere('id', (int) $f['faculty_id'])?->name ?? $f['faculty_id']), $url(['faculty_id' => null])];
    }
    if (filled($f['study_program_id'] ?? null)) {
        $activeFilters[] = ['Prodi: '.($studyPrograms->flatten()->firstWhere('id', (int) $f['study_program_id'])?->name ?? $f['study_program_id']), $url(['study_program_id' => null])];
    }
    if (filled($f['year'] ?? null)) {
        $activeFilters[] = ['Tahun: '.$f['year'], $url(['year' => null])];
    }
    if (filled($f['type'] ?? null)) {
        $activeFilters[] = ['Jenis: '.($typeLabels[$f['type']] ?? $f['type']), $url(['type' => null])];
    }
    if (filled($f['sdg'] ?? null)) {
        $activeFilters[] = ['SDG '.$f['sdg'].($sdgs->firstWhere('number', (int) $f['sdg']) ? ': '.$sdgs->firstWhere('number', (int) $f['sdg'])->short_name : ''), $url(['sdg' => null])];
    }
    if (filled($f['roadmap_topic_id'] ?? null)) {
        $topic = $topics->firstWhere('id', (int) $f['roadmap_topic_id']);
        $activeFilters[] = ['Roadmap: '.($topic ? $topic->year.' '.$topic->code : $f['roadmap_topic_id']), $url(['roadmap_topic_id' => null])];
    }
    $hasFilters = $activeFilters !== [];
@endphp

@push('head')
    <link href="{{ asset('css/maestro.css') }}" rel="stylesheet">
@endpush

@section('content')
<div class="container-fluid px-lg-5 py-4 pf rmx">
    <section class="rmx-hero" aria-labelledby="search-title">
        <span class="rmx-hero-icon" aria-hidden="true"><i class="bi bi-search"></i></span>
        <div class="flex-grow-1">
            <h1 id="search-title" class="rmx-title">Pencarian</h1>
            <p class="rmx-lead mb-0">Cari karya penelitian dan pengabdian kepada masyarakat menurut kata kunci, SDG, atau topik roadmap. Dosen dengan nama yang cocok ikut ditampilkan.</p>
        </div>
        <a href="{{ route('lentera.index') }}" class="btn btn-light btn-sm rmx-hero-action"><i class="bi bi-journal-bookmark me-1"></i>Telusuri seluruh katalog</a>
    </section>

    <ol class="rmx-steps" aria-label="Cara mencari">
        <li><span class="rmx-step-no">1</span><span><b>Ketik kata kunci</b> berupa judul, nama penulis, atau nama dosen.</span></li>
        <li><span class="rmx-step-no">2</span><span><b>Saring</b> menurut fakultas, prodi, tahun, jenis karya, SDG, atau topik roadmap.</span></li>
        <li><span class="rmx-step-no">3</span><span><b>Buka hasilnya</b>: rincian karya atau profil dosen di MAESTRO.</span></li>
    </ol>

    @if ($errors->any())
        <div class="alert alert-warning py-2 mt-3 mb-0">Beberapa filter tidak valid dan diabaikan: {{ implode(' ', $errors->all()) }}</div>
    @endif

    <div class="card rm-card">
        <div class="card-body p-4">
            <button class="btn btn-outline-secondary w-100 d-lg-none mb-3" type="button" data-bs-toggle="collapse" data-bs-target="#filterPanel" aria-expanded="false" aria-controls="filterPanel">
                <i class="bi bi-funnel me-1"></i>Filter
                @if ($hasFilters)
                    <span class="badge text-bg-secondary ms-1">{{ count($activeFilters) }}</span>
                @endif
            </button>

            <div class="rm-grid">
                {{-- Filter --}}
                <form id="filterPanel" class="rm-controls collapse d-lg-flex" action="{{ route('search') }}" method="GET">
                    <div>
                        <label class="rm-label" for="q">Kata kunci</label>
                        <input type="search" id="q" name="q" class="form-control form-control-sm" value="{{ $f['q'] ?? '' }}" maxlength="100" placeholder="Judul, penulis, kata kunci" autocomplete="off">
                    </div>
                    <div>
                        <label class="rm-label" for="faculty_id">Fakultas</label>
                        <select id="faculty_id" name="faculty_id" class="form-select form-select-sm">
                            <option value="">Semua fakultas</option>
                            @foreach ($faculties as $x)
                                <option value="{{ $x->id }}" @selected($sel('faculty_id', $x->id))>{{ $x->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="rm-label" for="study_program_id">Program studi</label>
                        <select id="study_program_id" name="study_program_id" class="form-select form-select-sm">
                            <option value="">Semua program studi</option>
                            @foreach ($studyPrograms as $facultyName => $programs)
                                <optgroup label="{{ $facultyName }}">
                                    @foreach ($programs as $x)
                                        <option value="{{ $x->id }}" @selected($sel('study_program_id', $x->id))>{{ $x->name }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="rm-label" for="type">Jenis karya</label>
                            <select id="type" name="type" class="form-select form-select-sm">
                                <option value="">Semua jenis</option>
                                @foreach ($typeLabels as $typeValue => $typeLabel)
                                    <option value="{{ $typeValue }}" @selected($sel('type', $typeValue))>{{ $typeLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="rm-label" for="year">Tahun</label>
                            <select id="year" name="year" class="form-select form-select-sm">
                                <option value="">Semua tahun</option>
                                @foreach ($years as $y)
                                    <option value="{{ $y }}" @selected($sel('year', $y))>{{ $y }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="rm-label" for="sdg">SDG</label>
                        <select id="sdg" name="sdg" class="form-select form-select-sm">
                            <option value="">Semua SDG</option>
                            @foreach ($sdgs as $s)
                                <option value="{{ $s->number }}" @selected($sel('sdg', $s->number))>{{ $s->number }}. {{ $s->short_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="rm-label" for="roadmap_topic_id">Topik roadmap</label>
                        <select id="roadmap_topic_id" name="roadmap_topic_id" class="form-select form-select-sm">
                            <option value="">Semua topik</option>
                            @foreach ($topicGroups as $group)
                                <optgroup label="{{ $group->first()->type->label() }}">
                                    @foreach ($group as $t)
                                        <option value="{{ $t->id }}" @selected($sel('roadmap_topic_id', $t->id))>{{ $t->year }} {{ $t->code }}: {{ \Illuminate\Support\Str::limit($t->title, 55) }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="rm-label" for="sort">Urutkan</label>
                        <select id="sort" name="sort" class="form-select form-select-sm">
                            <option value="latest" @selected($sel('sort', 'latest') || empty($f['sort']))>Terbaru</option>
                            <option value="downloads" @selected($sel('sort', 'downloads'))>Paling banyak diunduh</option>
                            <option value="oldest" @selected($sel('sort', 'oldest'))>Terlama</option>
                        </select>
                    </div>
                    <div class="d-flex align-items-center gap-3">
                        <button type="submit" class="btn btn-lentera btn-sm flex-grow-1"><i class="bi bi-search me-1"></i>Terapkan</button>
                        <a href="{{ route('search') }}" class="btn btn-link btn-sm p-0 text-body-secondary">Atur ulang</a>
                    </div>
                </form>

                {{-- Hasil --}}
                <div class="rm-results">
                    @if ($lecturers !== null && $lecturers['total'] > 0)
                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2">
                            <h2 class="h6 fw-bold mb-0">Dosen</h2>
                            <span class="small text-body-secondary">
                                {{ $lecturers['total'] }} dosen cocok
                                @if ($lecturers['total'] > $lecturers['items']->count())
                                    &middot; <a href="{{ route('maestro.index', ['q' => $f['q']]) }}">Lihat semua di MAESTRO</a>
                                @endif
                            </span>
                        </div>
                        <div class="row row-cols-1 row-cols-md-2 row-cols-xxl-3 g-3 mb-2">
                            @foreach ($lecturers['items'] as $lecturer)
                                <div class="col"><x-lecturer-card :lecturer="$lecturer" compact /></div>
                            @endforeach
                        </div>
                    @endif

                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2">
                        <h2 class="h6 fw-bold mb-0">Karya</h2>
                        <span class="small text-body-secondary">{{ $articles->total() }} karya ditemukan</span>
                    </div>

                    @if ($hasFilters)
                        <div class="rm-chips">
                            @foreach ($activeFilters as [$label, $removeUrl])
                                <a href="{{ $removeUrl }}" class="rm-tag prev text-decoration-none" title="Lepas filter">{{ $label }} <i class="bi bi-x-lg ms-1"></i></a>
                            @endforeach
                        </div>
                    @endif

                    @if ($articles->isEmpty())
                        <div class="rm-empty">
                            <strong>Tidak ada karya yang cocok.</strong>
                            Coba ubah atau kurangi filter, atau <a href="{{ route('search') }}">hapus semua filter</a>.
                        </div>
                    @else
                        <div class="row row-cols-1 row-cols-md-2 row-cols-xxl-3 g-3">
                            @foreach ($articles as $article)
                                <div class="col"><x-article-card :article="$article" /></div>
                            @endforeach
                        </div>
                    @endif

                    @if ($articles->hasPages())
                        <div class="mt-2">{{ $articles->links('pagination::bootstrap-5') }}</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
