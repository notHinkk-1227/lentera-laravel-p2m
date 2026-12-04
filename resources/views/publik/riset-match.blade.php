@extends('layouts.public')

@section('title', 'Riset Match')

@push('head')
    <link href="{{ asset('css/maestro.css') }}" rel="stylesheet">
@endpush

@section('content')
<div class="container-fluid px-lg-5 py-4">
    <h1 class="h3 mb-1">Riset Match</h1>
    <p class="text-body-secondary mb-0">Pilih topik riset atau ketik kata kunci, lalu temukan dosen Universitas Widyatama yang cocok diajak berkolaborasi.</p>

    <x-riset-match />
</div>

<script src="{{ asset('js/riset-match.js') }}"></script>
@endsection
