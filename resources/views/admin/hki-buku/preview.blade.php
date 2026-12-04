@extends('layouts.dashboard')

@section('title', 'Pratinjau impor HKI & Buku')

@section('content')
@php
    $stats = $result['stats'];
    $importable = $stats['new'] + $stats['updated'];
@endphp
<h1 class="h3 mb-1">Pratinjau impor HKI &amp; Buku</h1>
<p class="text-body-secondary">Belum ada data yang disimpan.</p>

@include('admin.hki-buku._report', ['result' => $result])

<div class="d-flex flex-wrap gap-2 my-4">
    @if ($importable > 0)
        <form method="POST" action="{{ route('admin.hki-buku.commit') }}">
            @csrf
            <button type="submit" class="btn btn-lentera"><i class="bi bi-check-lg me-1"></i>Impor {{ $importable }} karya</button>
        </form>
    @endif
    <form method="POST" action="{{ route('admin.hki-buku.cancel') }}">
        @csrf
        <button type="submit" class="btn btn-outline-secondary">{{ $importable > 0 ? 'Batal' : 'Kembali' }}</button>
    </form>
</div>

@if ($importable === 0)
    <div class="alert alert-info">Tidak ada data baru atau yang berubah untuk diimpor. Isi file sudah sama dengan data di MAESTRO.</div>
@endif
@endsection
