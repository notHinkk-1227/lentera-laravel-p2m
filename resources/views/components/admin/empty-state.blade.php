@props(['icon' => 'inbox', 'title', 'tone' => 'muted'])

<div class="empty-state">
    <span class="tile-icon tone-{{ $tone }}" aria-hidden="true"><i class="bi bi-{{ $icon }}"></i></span>
    <p class="empty-state-title">{{ $title }}</p>
    @if (! $slot->isEmpty())
        <p>{{ $slot }}</p>
    @endif
</div>
