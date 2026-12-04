@extends('layouts.dashboard')

@section('title', 'Hasil impor HKI & Buku')

@section('content')
@php $stats = $result['stats']; @endphp
<h1 class="h3 mb-1">Hasil impor HKI &amp; Buku</h1>

<div class="alert alert-success mt-3">
    <strong>{{ $stats['new'] }} karya baru</strong> dan <strong>{{ $stats['updated'] }} karya diperbarui</strong> berhasil disimpan.
    @if ($stats['unchanged'] > 0) {{ $stats['unchanged'] }} karya sudah sama dan tidak diubah.@endif
    @if ($stats['skipped'] > 0) {{ $stats['skipped'] }} baris dilewati.@endif
    @if ($stats['new_links'] > 0) {{ $stats['new_links'] }} tautan dosen baru ditambahkan.@endif
</div>

<div class="d-flex gap-2 mb-4">
    <a href="{{ route('maestro.index') }}" class="btn btn-lentera">Lihat MAESTRO</a>
    <a href="{{ route('admin.hki-buku.index') }}" class="btn btn-outline-secondary">Impor file lain</a>
</div>

@include('admin.hki-buku._report', ['result' => $result])
@endsection
