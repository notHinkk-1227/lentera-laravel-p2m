@props(['compact' => false])

<img src="{{ asset('images/brand/lentera-maestro-logo.png') }}" alt="" width="32" height="32" class="brand-logo brand-logo-on-light">
<img src="{{ asset('images/brand/lentera-maestro-logo-dark.png') }}" alt="" width="32" height="32" class="brand-logo brand-logo-on-dark">
<span class="brand-word @if ($compact) d-none d-sm-inline @endif">LENTERA &amp; MAESTRO</span>
