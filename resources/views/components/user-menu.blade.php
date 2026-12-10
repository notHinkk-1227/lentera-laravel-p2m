@props(['showDashboard' => false])

<div class="dropdown">
    <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
        <i class="bi bi-person-circle me-1"></i><span class="user-name">{{ auth()->user()->name }}</span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        @if ($showDashboard)
            <li><a class="dropdown-item" href="{{ route(auth()->user()->role->homeRoute()) }}"><i class="bi bi-speedometer2 me-2"></i>{{ __('Dasbor') }}</a></li>
            <li><hr class="dropdown-divider"></li>
        @endif
        <li>
            <form method="POST" action="{{ route('logout') }}" class="m-0">
                @csrf
                <button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>{{ __('Keluar') }}</button>
            </form>
        </li>
    </ul>
</div>
