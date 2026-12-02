@props(['lecturer', 'large' => false])

@if ($lecturer->photo_url)
    <img src="{{ asset($lecturer->photo_url) }}" alt="" class="avatar @if ($large) avatar-lg @endif" loading="lazy">
@else
    <span class="avatar @if ($large) avatar-lg @endif" aria-hidden="true">{{ $lecturer->initials }}</span>
@endif
