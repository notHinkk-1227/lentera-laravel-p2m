@extends('layouts.public')

@section('title', $lecturer->full_name)

@php
    $shownWorks = $works->take(100);
    $initialWorks = 3;

    // Tautan profil eksternal. Pakai ID langsung bila tersedia; jika tidak, cadangannya
    // halaman SINTA (Scopus) atau pencarian penulis Google Scholar.
    $scopusUrl = filled($lecturer->scopus_author_id)
        ? 'https://www.scopus.com/authid/detail.uri?authorId='.$lecturer->scopus_author_id
        : (filled($lecturer->sinta_id)
            ? 'https://sinta.kemdiktisaintek.go.id/authors/profile/'.$lecturer->sinta_id.'?view=scopus'
            : null);
    $scholarUrl = filled($lecturer->scholar_id)
        ? 'https://scholar.google.com/citations?user='.$lecturer->scholar_id.'&hl=id'
        : 'https://scholar.google.com/citations?view_op=search_authors&hl=id&mauthors='.rawurlencode($lecturer->name.' Widyatama');
    $indexCards = [
        ['kind-scopus', 'Scopus', $lecturer->scopus_docs, $lecturer->scopus_citations, $scopusUrl],
        ['kind-scholar', 'Google Scholar', $lecturer->gs_docs, $lecturer->gs_citations, $scholarUrl],
    ];
@endphp

@push('head')
    <link href="{{ asset('css/maestro.css') }}" rel="stylesheet">
@endpush

@section('content')
<div class="container-fluid px-lg-5 py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb small">
            <li class="breadcrumb-item"><a href="{{ route('maestro.index') }}">MAESTRO</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $lecturer->name }}</li>
        </ol>
    </nav>

    <div class="card">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap align-items-center gap-4">
                <x-lecturer-avatar :lecturer="$lecturer" large />
                <div style="flex: 1 1 300px; min-width: 0;">
                    <h1 class="h4 mb-1">{{ $lecturer->full_name }}</h1>
                    <div class="text-body-secondary">{{ $lecturer->academic_rank ?? 'Jabatan fungsional belum tersedia' }}</div>
                    <div class="small text-body-secondary">
                        {{ collect([$lecturer->studyProgram?->name, $lecturer->education ? 'Pendidikan terakhir '.$lecturer->education : null])->filter()->implode(' · ') ?: 'Program studi belum tersedia' }}
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <div class="stat-tile stat-tile-highlight">
                        <div class="fs-4 fw-bold lh-1">{{ $lecturer->scopus_h_index }}</div><div class="small">H-Index Scopus</div>
                    </div>
                    <div class="stat-tile">
                        <div class="fs-4 fw-bold lh-1">{{ $lecturer->gs_h_index }}</div><div class="small">H-Index Scholar</div>
                    </div>
                    <div class="stat-tile">
                        <div class="fs-4 fw-bold lh-1">{{ $lecturer->sinta_score_overall !== null ? number_format($lecturer->sinta_score_overall, 0, ',', '.') : '-' }}</div>
                        <div class="small">Skor SINTA</div>
                    </div>
                </div>
            </div>
            <div class="small text-body-secondary mt-3">
                @if ($lecturer->sinta_id) SINTA ID {{ $lecturer->sinta_id }} · @endif
                Scopus: {{ $lecturer->scopus_docs }} dokumen, {{ $lecturer->scopus_citations }} sitasi ·
                Google Scholar: {{ $lecturer->gs_docs }} dokumen, {{ $lecturer->gs_citations }} sitasi ·
                Web of Science: {{ $lecturer->wos_docs }} dokumen, {{ $lecturer->wos_citations }} sitasi
            </div>
            @if (filled($lecturer->bio))
                <p class="abstract mt-3 mb-0">{{ $lecturer->bio }}</p>
            @endif
            @if ($sdgCounts !== [])
                <div class="border-top mt-3 pt-3">
                    <div class="small fw-semibold mb-2">Perkiraan keselarasan SDG <span class="fw-normal text-body-secondary">(dari kata kunci judul karya)</span></div>
                    <div class="sdg-row">
                        @foreach ($sdgCounts as $number => $count)
                            <a href="{{ route('search', ['sdg' => $number]) }}" class="sdg-item" title="SDG {{ $number }}: {{ $sdgNames[$number] ?? '' }} ({{ $count }} karya)">
                                <img src="{{ asset(sprintf('images/sdg/sdg-%02d.png', $number)) }}" alt="SDG {{ $number }}: {{ $sdgNames[$number] ?? '' }}" loading="lazy">
                                <span class="sdg-count">{{ $count }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="row row-cols-2 row-cols-md-3 row-cols-xl-6 g-3 mt-1">
        @foreach (\App\Enums\WorkType::cases() as $kind)
            @php
                $values = $stats['perYear'][$kind->value];
                $max = max(max($values), 1);
            @endphp
            <div class="col">
                <div class="card stat-card h-100 kind-{{ strtolower($kind->value) }}">
                    <div class="card-body">
                        <div class="fw-medium small">{{ $kind->label() }}</div>
                        <div class="fs-2 fw-bold lh-sm">{{ $stats['counts'][$kind->value] }}</div>
                        <div class="bars" aria-hidden="true">
                            @foreach ($years as $year)
                                <span title="{{ $year }}: {{ $values[$year] }}" style="height: {{ max(8, (int) round($values[$year] / $max * 100)) }}%; opacity: {{ $values[$year] > 0 ? 1 : 0.25 }};"></span>
                            @endforeach
                        </div>
                        <div class="bar-years" aria-hidden="true">
                            @foreach ($years as $year)<span>{{ substr((string) $year, 2) }}</span>@endforeach
                        </div>
                    </div>
                </div>
            </div>
        @endforeach

        @foreach ($indexCards as [$indexClass, $indexLabel, $docs, $citations, $profileUrl])
            <div class="col">
                <div class="card stat-card h-100 {{ $indexClass }} {{ $profileUrl ? 'stat-card-link' : '' }}">
                    <div class="card-body">
                        <div class="fw-medium small">
                            {{ $indexLabel }}
                            @if ($profileUrl)<i class="bi bi-box-arrow-up-right ms-1" style="font-size: .7em;" aria-hidden="true"></i>@endif
                        </div>
                        <div class="fs-2 fw-bold lh-sm">{{ number_format($docs, 0, ',', '.') }}</div>
                        <div class="small">dokumen</div>
                        <div class="mt-2">
                            <span class="fs-5 fw-bold">{{ number_format($citations, 0, ',', '.') }}</span>
                            <span class="small">sitasi</span>
                        </div>
                        @if ($profileUrl)
                            <a href="{{ $profileUrl }}" target="_blank" rel="noopener noreferrer"
                               class="stretched-link" aria-label="Buka profil {{ $indexLabel }} {{ $lecturer->name }}"></a>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mt-1">
        <div class="col-12 col-lg-8">
            <div class="card">
                <div class="card-body">
                    <h2 class="h6 fw-semibold mb-3">Karya penelitian dan PkM ({{ $works->count() }})</h2>
                    @forelse ($shownWorks as $work)
                        @if ($loop->index === $initialWorks)
                            <div id="works-more" hidden>
                        @endif
                        <div class="py-3 border-top">
                            @if ($work->relevance_score !== null)
                                <span class="badge badge-highlight float-end ms-2" title="Skor relevansi terhadap road map">Relevansi {{ $work->relevance_score }}</span>
                            @endif
                            <span class="kind-tag me-1 kind-{{ strtolower($work->type->value) }}">{{ $work->type->label() }}</span>
                            <span class="small text-body-secondary">{{ $work->year }}</span>
                            <div class="fw-medium">
                                <a href="{{ route('articles.show', $work->id) }}">{{ $work->title }}</a>
                            </div>
                            <div class="small text-body-secondary">
                                {{ $work->detail }}@if ($work->roadmap_note) · Road map {{ \Illuminate\Support\Str::limit($work->roadmap_note, 70) }}@endif
                            </div>
                            @php($others = $work->authors->where('id', '!=', $lecturer->id))
                            @if ($others->isNotEmpty())
                                <div class="small text-body-secondary name-list quiet-links">
                                    Bersama:
                                    @foreach ($others as $other)
                                        <span>@if ($other->lecturerProfile?->is_public)<a href="{{ route('maestro.show', $other->lecturerProfile->slug) }}">{{ $other->name }}</a>@else{{ $other->name }}@endif</span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                        @if ($loop->last && $shownWorks->count() > $initialWorks)
                            </div>
                        @endif
                    @empty
                        <p class="text-body-secondary mb-0">Belum ada karya penelitian atau PkM yang tercatat untuk dosen ini.</p>
                    @endforelse

                    @if ($shownWorks->count() > $initialWorks)
                        <button type="button" id="works-toggle" class="btn btn-sm btn-outline-secondary w-100 mt-2"
                                data-more="Lihat {{ $shownWorks->count() - $initialWorks }} karya lainnya" data-less="Tampilkan lebih sedikit" aria-expanded="false">
                            Lihat {{ $shownWorks->count() - $initialWorks }} karya lainnya
                        </button>
                    @endif
                    @if ($works->count() > $shownWorks->count())
                        <p class="small text-body-secondary border-top pt-3 mt-3 mb-0">Menampilkan {{ $shownWorks->count() }} karya terbaru dari {{ $works->count() }}.</p>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h6 fw-semibold mb-3">Jaringan kolaborasi</h2>
                    @if (count($network['nodes']) > 1)
                        <div id="network" class="network" role="img" aria-label="Grafik jaringan kolaborasi" data-base="{{ url('/maestro') }}"></div>
                        <div class="mt-3">
                            @foreach ($collaborators as $collaborator)
                                <a href="{{ route('maestro.show', $collaborator->slug) }}" class="badge rounded-pill bg-body-tertiary text-body border text-decoration-none me-1 mb-1 fw-normal">
                                    {{ $collaborator->name }} <b class="ms-1">{{ $collaborator->weight }}</b>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <p class="text-body-secondary small mb-0">Belum ada karya bersama dengan dosen lain.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

</div>

<script>
    (function () {
        var button = document.getElementById('works-toggle');
        var more = document.getElementById('works-more');
        if (!button || !more) { return; }
        button.addEventListener('click', function () {
            more.hidden = !more.hidden;
            button.textContent = more.hidden ? button.dataset.more : button.dataset.less;
            button.setAttribute('aria-expanded', String(!more.hidden));
        });
    })();
</script>

@if (count($network['nodes']) > 1)
    <script type="application/json" id="network-data">{!! json_encode($network, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
    <script src="{{ asset('vendor/d3/d3.min.js') }}"></script>
    <script src="{{ asset('js/maestro-network.js') }}"></script>
@endif
@endsection
