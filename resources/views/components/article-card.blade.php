@props(['article', 'views' => null])
@php
    $cover = \App\Support\CoverImage::forWork($article);
    $names = $article->authors->pluck('name');
    $by = $names->isEmpty()
        ? '-'
        : ($names->count() > 1 ? __(':name dkk.', ['name' => $names->first()]) : $names->first());
@endphp
<a href="{{ route('articles.show', $article->id) }}" class="card h-100 article-card text-decoration-none">
    <img class="cover card-img-top" src="{{ asset($cover['src']) }}" style="object-position: {{ $cover['position'] }}" alt="" loading="lazy">
    <div class="card-body">
        <span class="badge text-bg-secondary mb-2">{{ $article->type->label() }}</span>
        <h3 class="h6 card-title text-body">{{ $article->title }}</h3>
        <p class="small text-body-secondary mb-0">{{ $by }}</p>
    </div>
    <div class="card-footer small text-body-secondary d-flex justify-content-between gap-2">
        <span class="card-source" title="{{ $article->faculty?->name }}"><span class="text-truncate">{{ $article->faculty?->name }}</span><span class="flex-shrink-0">&nbsp;&middot; {{ $article->year }}</span></span>
        @if ($views !== null)
            <span title="{{ __('Dilihat') }}"><i class="bi bi-eye me-1"></i>{{ \App\Support\LocalNumber::format($views) }}</span>
        @else
            <span title="{{ __('Diunduh') }}"><i class="bi bi-download me-1"></i>{{ $article->download_count }}</span>
        @endif
    </div>
</a>
