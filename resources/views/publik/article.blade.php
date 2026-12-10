@extends('layouts.public')

@php
    $cover = \App\Support\CoverImage::forWork($article);
    $topic = $article->roadmapTopic;
    $authors = $article->authors;
    $scholarUrl = $article->scholar_url ?: 'https://scholar.google.com/scholar?q='.urlencode($article->title);
@endphp

@section('title', $article->title)

@push('head')
    <meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags((string) $article->abstract), 160) }}">
    <meta name="citation_title" content="{{ $article->title }}">
    @foreach ($authors as $author)
        <meta name="citation_author" content="{{ $author->name }}">
    @endforeach
    <meta name="citation_publication_date" content="{{ $article->year }}">
    <meta name="citation_publisher" content="Universitas Widyatama">
    <meta name="citation_abstract_html_url" content="{{ route('articles.show', $article->id) }}">
    @if ($article->doi)
        <meta name="citation_doi" content="{{ $article->doi }}">
    @endif
    @foreach ($article->keywords as $keyword)
        <meta name="citation_keywords" content="{{ $keyword->keyword }}">
    @endforeach
@endpush

@section('content')
<div class="container-fluid px-lg-5 py-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb small">
            <li class="breadcrumb-item"><a href="{{ route('lentera.index') }}">LENTERA</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ __('Karya') }}</li>
        </ol>
    </nav>

    <div class="row g-4">
        <article class="col-lg-8">
            <span class="badge text-bg-secondary">{{ $article->type->label() }}</span>
            <h1 class="h2 mt-2">{{ $article->title }}</h1>

            <p class="text-body-secondary mb-1 name-list quiet-links">
                @forelse ($authors as $author)
                    <span>@if ($author->pivot->corresponding)<i class="bi bi-envelope-fill small me-1" title="{{ __('Penulis korespondensi') }}"></i>@endif<span>@if ($author->lecturerProfile?->is_public)<a href="{{ route('maestro.show', $author->lecturerProfile->slug) }}">{{ $author->full_name }}</a>@else{{ $author->full_name }}@endif</span></span>
                @empty
                    {{ $article->authors_text ?: '-' }}
                @endforelse
            </p>
            @if ($authors->isNotEmpty() && filled($article->authors_text))
                <p class="small text-body-secondary mb-1">{{ __('Daftar penulis menurut sumber: :authors', ['authors' => $article->authors_text]) }}</p>
            @endif
            <p class="small text-body-secondary">{{ $article->faculty?->name }} &middot; {{ $article->studyProgram?->name }} &middot; {{ $article->year }}</p>
            @if ($article->venue)
                <p class="small text-body-secondary">{{ $article->venue }}@if ($article->venue_classification) &middot; {{ $article->venue_classification }}@endif</p>
            @endif

            @if (filled($article->abstract))
                <h2 class="h5 mt-4">{{ __('Abstrak') }}</h2>
                <p class="abstract">{{ $article->abstract }}</p>
            @endif

            @if ($article->keywords->isNotEmpty())
                <h2 class="h5 mt-4">{{ __('Kata kunci') }}</h2>
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($article->keywords as $keyword)
                        <a class="pill badge rounded-pill text-bg-secondary" href="{{ route('lentera.index', ['q' => $keyword->keyword]) }}">{{ $keyword->keyword }}</a>
                    @endforeach
                </div>
            @endif

            @if ($article->sdgs->isNotEmpty())
                <h2 class="h5 mt-4">{{ __('Tujuan Pembangunan Berkelanjutan') }}</h2>
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($article->sdgs as $sdg)
                        <a href="{{ route('lentera.index', ['sdg' => $sdg->number]) }}" class="text-decoration-none" title="SDG {{ $sdg->number }}: {{ __($sdg->name) }}">
                            <img src="{{ asset(sprintf('images/sdg/sdg-%02d.png', $sdg->number)) }}" alt="SDG {{ $sdg->number }}: {{ __($sdg->name) }}" width="64" height="64" loading="lazy">
                        </a>
                    @endforeach
                </div>
            @endif
        </article>

        <aside class="col-lg-4">
            <div class="card mb-3">
                <img class="card-img-top" src="{{ asset($cover['src']) }}" alt="" style="aspect-ratio: 16 / 9; object-fit: cover; object-position: {{ $cover['position'] }}; image-rendering: pixelated;">
                <div class="card-body d-grid gap-2">
                    @if ($article->download_url)
                        <a class="btn btn-lentera" href="{{ route('articles.download', $article->id) }}" rel="nofollow noopener">
                            <i class="bi bi-box-arrow-up-right me-1"></i>{{ __('Buka karya') }}
                        </a>
                    @endif
                    <a class="btn btn-outline-secondary" href="{{ $scholarUrl }}" target="_blank" rel="noopener noreferrer">
                        <i class="bi bi-mortarboard me-1"></i>{{ $article->scholar_url ? 'Google Scholar' : __('Cari di Google Scholar') }}
                    </a>
                    @if ($article->scopus_url)
                        <a class="btn btn-outline-secondary" href="{{ $article->scopus_url }}" target="_blank" rel="noopener noreferrer">Scopus</a>
                    @endif
                    @if ($article->doi)
                        <a class="btn btn-outline-secondary" href="https://doi.org/{{ $article->doi }}" target="_blank" rel="noopener noreferrer">DOI: {{ $article->doi }}</a>
                    @endif
                    @if ($article->sinta_url)
                        <a class="btn btn-outline-secondary" href="{{ $article->sinta_url }}" target="_blank" rel="noopener noreferrer">SINTA</a>
                    @endif
                </div>
            </div>

            <div class="card mb-3">
                <ul class="list-group list-group-flush small">
                    <li class="list-group-item d-flex justify-content-between"><span class="text-body-secondary">{{ __('Fakultas') }}</span><span>{{ $article->faculty?->name }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-body-secondary">{{ __('Tahun') }}</span><span>{{ $article->year }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-body-secondary">{{ __('Masuk katalog') }}</span><span>{{ $article->published_at?->translatedFormat('j F Y') }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-body-secondary">{{ __('Diunduh') }}</span><span>{{ \App\Support\LocalNumber::choice(':count kali', $article->download_count) }}</span></li>
                    @if ($topic)
                        <li class="list-group-item">
                            <span class="text-body-secondary d-block">{{ __('Topik roadmap') }}</span>
                            {{ $topic->stream?->name ? $topic->stream->name.' · ' : '' }}{{ $topic->year }} {{ $topic->code }}: {{ $topic->title }}
                        </li>
                    @endif
                    @if ($article->themes->isNotEmpty())
                        <li class="list-group-item"><span class="text-body-secondary d-block">{{ __('Tema') }}</span>{{ $article->themes->pluck('name')->implode(', ') }}</li>
                    @endif
                    @if ($article->pkmFocusAreas->isNotEmpty())
                        <li class="list-group-item"><span class="text-body-secondary d-block">{{ __('Bidang fokus PkM') }}</span>{{ $article->pkmFocusAreas->pluck('name')->implode(', ') }}</li>
                    @endif
                    @if ($article->region)
                        <li class="list-group-item d-flex justify-content-between"><span class="text-body-secondary">{{ __('Wilayah') }}</span><span>{{ $article->region->label() }}</span></li>
                    @endif
                    @if ($article->partner)
                        <li class="list-group-item d-flex justify-content-between"><span class="text-body-secondary">{{ __('Mitra') }}</span><span>{{ $article->partner }}</span></li>
                    @endif
                </ul>
            </div>

        </aside>
    </div>

    @if ($similar->isNotEmpty())
        <h2 class="h4 mt-5 mb-3">{{ __('Karya serupa') }}</h2>
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xxl-5 g-3">
            @foreach ($similar as $item)
                <div class="col d-flex flex-column">
                    <x-article-card :article="$item['work']" />
                    <p class="small text-body-secondary text-truncate mt-1 mb-0" title="{{ implode(' · ', $item['reasons']) }}">{{ implode(' · ', $item['reasons']) }}</p>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
