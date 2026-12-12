@extends('layouts.public')

@section('title', $lecturer->full_name)

@php
    $shownWorks = $works->take(100);
    $initialWorks = 3;
@endphp

@push('head')
    <link href="{{ asset('css/maestro.css') }}" rel="stylesheet">
@endpush

@section('content')
@php
    $fmt = fn ($n): string => \App\Support\LocalNumber::format($n);
    $titleSuffix = $lecturer->title_suffix;
    $nameWithPrefix = trim(($lecturer->title_prefix ? $lecturer->title_prefix.' ' : '').$lecturer->name);
    // Sumber indeks sitasi. WOS hanya tampil bila dosen punya dokumen di sana.
    // Tanpa Scopus Author ID, kartu Scopus menaut ke tab Scopus di profil SINTA dosen.
    $sources = [
        ['class' => 'kind-scopus', 'icon' => 'bi-journal-check', 'label' => 'Scopus', 'h' => $lecturer->scopus_h_index, 'docs' => $lecturer->scopus_docs, 'citations' => $lecturer->scopus_citations,
            'url' => $lecturer->scopus_url ?? $lecturer->sinta_scopus_url,
            'linkText' => $lecturer->scopus_url !== null ? __('Buka profil Scopus') : __('Lihat data Scopus di SINTA'), 'showMissing' => false],
        ['class' => 'kind-scholar', 'icon' => 'bi-mortarboard', 'label' => 'Google Scholar', 'h' => $lecturer->gs_h_index, 'docs' => $lecturer->gs_docs, 'citations' => $lecturer->gs_citations,
            'url' => $lecturer->scholar_url, 'linkText' => __('Buka profil Google Scholar'), 'showMissing' => true],
    ];
    if ($lecturer->wos_docs > 0) {
        $sources[] = ['class' => 'kind-wos', 'icon' => 'bi-globe2', 'label' => 'Web of Science', 'h' => $lecturer->wos_h_index, 'docs' => $lecturer->wos_docs, 'citations' => $lecturer->wos_citations, 'url' => null, 'linkText' => null, 'showMissing' => false];
    }
    $kindIcons = ['RESEARCH' => 'bi-journal-text', 'PKM' => 'bi-people', 'HKI' => 'bi-award', 'BUKU' => 'bi-book'];
@endphp
<div class="container-fluid px-lg-5 py-4 pf">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb small">
            <li class="breadcrumb-item"><a href="{{ route('maestro.index') }}">MAESTRO</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $lecturer->name }}</li>
        </ol>
    </nav>

    {{-- Kepala profil --}}
    <section class="card pf-hero" aria-labelledby="pf-name">
        <div class="pf-hero-band" aria-hidden="true"></div>
        <div class="card-body pf-hero-body">
            <div class="pf-identity">
                <x-lecturer-avatar :lecturer="$lecturer" large />
                <div class="pf-identity-text">
                    <h1 id="pf-name" class="pf-name">{{ $nameWithPrefix }}@if ($titleSuffix)<span class="pf-titles">, {{ $titleSuffix }}</span>@endif</h1>
                    <ul class="pf-meta list-unstyled">
                        <li><i class="bi bi-person-badge" aria-hidden="true"></i><span>{{ $lecturer->academic_rank ?? __('Jabatan fungsional belum tersedia') }}</span></li>
                        <li><i class="bi bi-diagram-3" aria-hidden="true"></i><span>{{ $lecturer->studyProgram?->name ?? __('Program studi belum tersedia') }}@if ($lecturer->faculty)<span class="text-body-secondary"> &middot; {{ $lecturer->faculty->name }}</span>@endif</span></li>
                        @if ($lecturer->education)
                            <li><i class="bi bi-mortarboard" aria-hidden="true"></i><span>{{ __('Pendidikan terakhir :level', ['level' => $lecturer->education]) }}</span></li>
                        @endif
                        @if ($lecturer->sinta_id)
                            <li><i class="bi bi-hash" aria-hidden="true"></i><span>SINTA ID {{ $lecturer->sinta_id }}</span></li>
                        @endif
                    </ul>
                </div>
            </div>
            @if (filled($lecturer->bio))
                <p class="abstract mt-3 mb-0">{{ $lecturer->bio }}</p>
            @endif
            @if ($sdgCounts !== [])
                <div class="pf-sdg">
                    <div class="small fw-semibold mb-2">{{ __('Perkiraan keselarasan SDG') }} <span class="fw-normal text-body-secondary">({{ __('dari kata kunci judul karya') }})</span></div>
                    <div class="sdg-row">
                        @foreach ($sdgCounts as $number => $count)
                            @php
                                $sdgName = isset($sdgNames[$number]) ? __($sdgNames[$number]) : '';
                            @endphp
                            <a href="{{ route('lentera.index', ['sdg' => $number]) }}" class="sdg-item" title="SDG {{ $number }}: {{ $sdgName }} ({{ \App\Support\LocalNumber::choice(':count karya', $count) }})">
                                <img src="{{ asset(sprintf('images/sdg/sdg-%02d.png', $number)) }}" alt="SDG {{ $number }}: {{ $sdgName }}" loading="lazy">
                                <span class="sdg-count">{{ $count }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </section>

    {{-- Indeks dan sitasi: di atas empat kartu jumlah karya --}}
    <section class="card pf-index mt-3" aria-labelledby="pf-index-title">
        <div class="card-body">
            <h2 id="pf-index-title" class="pf-section-title">{{ __('Indeks & sitasi') }}</h2>
            <div class="pf-index-grid">
                @foreach ($sources as $source)
                    @php
                        $empty = $source['docs'] == 0 && $source['citations'] == 0 && $source['h'] == 0;
                    @endphp
                    <div class="pf-source {{ $source['class'] }}">
                        <div class="pf-source-head"><i class="bi {{ $source['icon'] }}" aria-hidden="true"></i>{{ $source['label'] }}</div>
                        @if ($empty)
                            <div class="pf-source-empty">{{ __('Belum ada data') }}</div>
                        @else
                            <div class="pf-source-main"><span class="pf-big">{{ $fmt($source['h']) }}</span><span class="pf-big-label">H-index</span></div>
                            <div class="pf-source-sub"><b>{{ $fmt($source['docs']) }}</b> {{ \App\Support\LocalNumber::choice('dokumen', $source['docs']) }}<span aria-hidden="true"> &middot; </span><b>{{ $fmt($source['citations']) }}</b> {{ \App\Support\LocalNumber::choice('sitasi', $source['citations']) }}</div>
                        @endif
                        @if ($source['url'])
                            <a href="{{ $source['url'] }}" class="pf-source-link" target="_blank" rel="noopener noreferrer">{{ $source['linkText'] }} <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
                        @elseif ($source['showMissing'])
                            <span class="pf-source-missing">{{ __('Tautan profil belum tersedia') }}</span>
                        @endif
                    </div>
                @endforeach
                <div class="pf-source kind-sinta">
                    <div class="pf-source-head"><i class="bi bi-bar-chart-line" aria-hidden="true"></i>{{ __('Skor SINTA') }}</div>
                    @if ($lecturer->sinta_score_overall === null)
                        <div class="pf-source-empty">{{ __('Belum ada data') }}</div>
                    @else
                        <div class="pf-source-main"><span class="pf-big">{{ $fmt($lecturer->sinta_score_overall) }}</span><span class="pf-big-label">{{ __('keseluruhan') }}</span></div>
                        <div class="pf-source-sub"><b>{{ $fmt($lecturer->sinta_score_3yr) }}</b> {{ __('dalam 3 tahun terakhir') }}</div>
                    @endif
                </div>
            </div>
        </div>
    </section>

    {{-- Jumlah karya per jenis --}}
    <div class="pf-counts row row-cols-2 row-cols-lg-4 g-3 mt-0">
        @foreach (\App\Enums\WorkType::cases() as $kind)
            @php
                $values = $stats['perYear'][$kind->value];
                $total = $stats['counts'][$kind->value];
                $max = max(max($values), 1);
            @endphp
            <div class="col">
                <div class="card pf-count kind-{{ strtolower($kind->value) }} h-100 @if ($total === 0) is-zero @endif">
                    <div class="card-body">
                        <div class="pf-count-head">
                            <span class="pf-count-icon"><i class="bi {{ $kindIcons[$kind->value] }}" aria-hidden="true"></i></span>
                            <span class="pf-count-label">{{ $kind->label() }}</span>
                        </div>
                        <div class="pf-count-number">{{ $fmt($total) }}</div>
                        @if ($total > 0)
                            <div class="bars" aria-hidden="true">
                                @foreach ($years as $year)
                                    <span title="{{ $year }}: {{ $values[$year] }}" style="height: {{ max(8, (int) round($values[$year] / $max * 100)) }}%; opacity: {{ $values[$year] > 0 ? 1 : 0.25 }};"></span>
                                @endforeach
                            </div>
                            <div class="bar-years" aria-hidden="true">
                                @foreach ($years as $year)<span>{{ substr((string) $year, 2) }}</span>@endforeach
                            </div>
                        @else
                            <div class="pf-count-none">{{ __('Belum ada') }}</div>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mt-1">
        <div class="col-12 col-lg-8">
            <section class="card h-100" aria-labelledby="pf-works-title">
                <div class="card-body">
                    <h2 id="pf-works-title" class="pf-section-title">{{ __('Karya') }} <span class="pf-section-count">{{ $works->count() }}</span></h2>
                    @forelse ($shownWorks as $work)
                        @if ($loop->index === $initialWorks)
                            <div id="works-more" hidden>
                        @endif
                        <article class="pf-work">
                            <div class="pf-work-year">{{ $work->year }}</div>
                            <div class="pf-work-body">
                                <div class="pf-work-tags">
                                    <span class="kind-tag kind-{{ strtolower($work->type->value) }}">{{ $work->type->label() }}</span>
                                    @if ($work->relevance_score !== null)
                                        <span class="badge badge-highlight" title="{{ __('Skor relevansi terhadap road map') }}">{{ __('Relevansi :score', ['score' => $work->relevance_score]) }}</span>
                                    @endif
                                </div>
                                {{-- HKI dan buku tidak punya halaman rincian, jadi judulnya tanpa tautan. --}}
                                <h3 class="pf-work-title">@if ($work->type->hasDetailPage())<a href="{{ route('articles.show', $work->id) }}">{{ $work->title }}</a>@else{{ $work->title }}@endif</h3>
                                @if ($work->detail || $work->roadmap_note)
                                    <div class="pf-work-meta">{{ $work->detail }}@if ($work->roadmap_note) &middot; Road map {{ \Illuminate\Support\Str::limit($work->roadmap_note, 70) }}@endif</div>
                                @endif
                                @php
                                    $others = $work->authors->where('id', '!=', $lecturer->id);
                                @endphp
                                @if ($others->isNotEmpty())
                                    <div class="pf-work-meta name-list quiet-links">
                                        <i class="bi bi-people" aria-hidden="true"></i>
                                        @foreach ($others as $other)
                                            <span>@if ($other->lecturerProfile?->is_public)<a href="{{ route('maestro.show', $other->lecturerProfile->slug) }}">{{ $other->name }}</a>@else{{ $other->name }}@endif</span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </article>
                        @if ($loop->last && $shownWorks->count() > $initialWorks)
                            </div>
                        @endif
                    @empty
                        <p class="text-body-secondary mb-0">{{ __('Belum ada karya yang tercatat untuk dosen ini.') }}</p>
                    @endforelse

                    @if ($shownWorks->count() > $initialWorks)
                        @php
                            $moreLabel = \App\Support\LocalNumber::choice('Lihat :count karya lainnya', $shownWorks->count() - $initialWorks);
                        @endphp
                        <button type="button" id="works-toggle" class="btn btn-sm btn-outline-secondary w-100 mt-2"
                                data-more="{{ $moreLabel }}" data-less="{{ __('Tampilkan lebih sedikit') }}" aria-expanded="false">
                            {{ $moreLabel }}
                        </button>
                    @endif
                    @if ($works->count() > $shownWorks->count())
                        <p class="small text-body-secondary border-top pt-3 mt-3 mb-0">{{ __('Menampilkan :shown karya terbaru dari :total.', ['shown' => $shownWorks->count(), 'total' => $fmt($works->count())]) }}</p>
                    @endif
                </div>
            </section>
        </div>

        <div class="col-12 col-lg-4">
            <section class="card h-100" aria-labelledby="pf-network-title">
                <div class="card-body">
                    <h2 id="pf-network-title" class="pf-section-title">{{ __('Jaringan kolaborasi') }}</h2>
                    @if (count($network['nodes']) > 1)
                        <div id="network" class="network" role="img" aria-label="{{ __('Grafik jaringan kolaborasi') }}" data-base="{{ route('maestro.index', [], false) }}"></div>
                        <div class="mt-3">
                            @foreach ($collaborators as $collaborator)
                                <a href="{{ route('maestro.show', $collaborator->slug) }}" class="badge rounded-pill bg-body-tertiary text-body border text-decoration-none me-1 mb-1 fw-normal">
                                    {{ $collaborator->name }} <b class="ms-1">{{ $collaborator->weight }}</b>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <p class="text-body-secondary small mb-0">{{ __('Belum ada karya bersama dengan dosen lain.') }}</p>
                    @endif
                </div>
            </section>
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
