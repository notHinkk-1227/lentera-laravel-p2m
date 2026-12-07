@props(['title', 'subtitle' => null, 'icon' => null, 'tone' => 'brand'])

<header class="page-head">
    <div class="page-head-main">
        @if ($icon)
            <span class="tile-icon tone-{{ $tone }}" aria-hidden="true"><i class="bi bi-{{ $icon }}"></i></span>
        @endif
        <div class="min-w-0">
            <h1 class="page-head-title">{{ $title }}</h1>
            @if ($subtitle)<p class="page-head-sub">{{ $subtitle }}</p>@endif
        </div>
    </div>
    @if (! $slot->isEmpty())
        <div class="page-head-actions">{{ $slot }}</div>
    @endif
</header>
