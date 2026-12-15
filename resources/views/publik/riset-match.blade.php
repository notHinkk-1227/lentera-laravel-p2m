@extends('layouts.public')

@section('title', 'Riset Match')

@push('head')
    {{-- ?v= berubah setiap file diperbarui, supaya browser tidak memakai versi lama setelah deploy. --}}
    <link href="{{ asset('css/maestro.css') }}?v={{ filemtime(public_path('css/maestro.css')) }}" rel="stylesheet">
@endpush

@section('content')
<div class="container-fluid px-lg-5 py-4 pf rmx">
    <section class="rmx-hero" aria-labelledby="rmx-title">
        <span class="rmx-hero-icon" aria-hidden="true"><i class="bi bi-people"></i></span>
        <div>
            <h1 id="rmx-title" class="rmx-title">Riset Match</h1>
            <p class="rmx-lead mb-0">{{ __('Pilih SDG atau ketik kata kunci, lalu temukan dosen Universitas Widyatama yang cocok diajak berkolaborasi.') }}</p>
        </div>
    </section>

    <ol class="rmx-steps" aria-label="{{ __('Cara kerja') }}">
        <li><span class="rmx-step-no">1</span><span><b>{{ __('Pilih SDG') }}</b> {{ __('yang sesuai dengan minat riset Anda.') }}</span></li>
        <li><span class="rmx-step-no">2</span><span><b>{{ __('Tambahkan kata kunci') }}</b> {{ __('bila perlu, dan saring menurut jenis karya atau prodi.') }}</span></li>
        <li><span class="rmx-step-no">3</span><span><b>{{ __('Lihat dosen') }}</b> {{ __('yang karyanya paling dekat, lalu buka profilnya.') }}</span></li>
    </ol>

    <x-riset-match :heading="false" />
</div>

<script src="{{ asset('js/riset-match.js') }}?v={{ filemtime(public_path('js/riset-match.js')) }}"></script>
@endsection
