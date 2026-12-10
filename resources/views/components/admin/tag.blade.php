@props(['tone' => 'muted', 'icon' => null])

<span class="tag tone-{{ $tone }}">@if ($icon)<i class="bi bi-{{ $icon }}" aria-hidden="true"></i>@endif{{ $slot }}</span>
