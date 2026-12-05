@extends('layouts.public')

@section('title', 'Riset Match')

@push('head')
    <link href="{{ asset('css/maestro.css') }}" rel="stylesheet">
@endpush

@section('content')
<div class="container-fluid px-lg-5 py-4 pf rmx">
    <section class="rmx-hero" aria-labelledby="rmx-title">
        <span class="rmx-hero-icon" aria-hidden="true"><i class="bi bi-people"></i></span>
        <div>
            <h1 id="rmx-title" class="rmx-title">Riset Match</h1>
            <p class="rmx-lead mb-0">Pilih topik riset atau ketik kata kunci, lalu temukan dosen Universitas Widyatama yang cocok diajak berkolaborasi.</p>
        </div>
    </section>

    <ol class="rmx-steps" aria-label="Cara kerja">
        <li><span class="rmx-step-no">1</span><span><b>Pilih topik</b> riset yang Anda minati.</span></li>
        <li><span class="rmx-step-no">2</span><span><b>Tambahkan kata kunci</b> bila perlu, dan saring menurut jenis karya atau prodi.</span></li>
        <li><span class="rmx-step-no">3</span><span><b>Lihat dosen</b> yang karyanya paling dekat, lalu buka profilnya.</span></li>
    </ol>

    <x-riset-match :heading="false" />
</div>

<script src="{{ asset('js/riset-match.js') }}"></script>
@endsection
