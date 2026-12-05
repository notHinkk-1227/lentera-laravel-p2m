@extends('layouts.dashboard')

@section('title', 'Pratinjau impor')

@section('content')
<h1 class="h3 mb-1">Pratinjau impor: {{ $kind->label() }}</h1>
<p class="text-body-secondary">File: {{ $fileName }}. Belum ada data yang disimpan.</p>

<div class="row row-cols-2 row-cols-md-5 g-3 mb-4">
    <div class="col"><div class="card h-100"><div class="card-body"><p class="small text-body-secondary mb-1">Total baris</p><p class="h2 mb-0">{{ $report->total() }}</p></div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body"><p class="small text-body-secondary mb-1">Siap diimpor</p><p class="h2 mb-0 text-success">{{ $report->ok() }}</p></div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body"><p class="small text-body-secondary mb-1">Dilewati</p><p class="h2 mb-0">{{ $report->duplicates() }}</p></div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body"><p class="small text-body-secondary mb-1">Perlu diperiksa</p><p class="h2 mb-0 text-warning">{{ $report->reviews() }}</p></div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body"><p class="small text-body-secondary mb-1">Bermasalah</p><p class="h2 mb-0 text-danger">{{ $report->errors() }}</p></div></div></div>
</div>

<div class="d-flex flex-wrap gap-2 mb-4">
    @if ($report->ok() > 0)
        <form method="POST" action="{{ route('admin.import.commit') }}" id="commit-form">
            @csrf
            <button type="submit" class="btn btn-lentera"><i class="bi bi-check-lg me-1"></i>Impor {{ $report->ok() }} {{ $kind->unit() }}</button>
        </form>
    @endif
    <form method="POST" action="{{ route('admin.import.cancel') }}">
        @csrf
        <button type="submit" class="btn btn-outline-secondary">Batal</button>
    </form>
</div>

@if ($report->ok() === 0)
    <div class="alert alert-warning">Tidak ada baris yang bisa diimpor. Perbaiki file sesuai keterangan di bawah, lalu unggah kembali.</div>
@endif

@if ($report->reviews() > 0)
    <div class="alert alert-warning">{{ $report->reviews() }} baris belum disimpan karena namanya mirip penulis yang sudah ada. Centang "Orangnya sama" pada baris yang ingin ditautkan, lalu klik tombol impor. Baris yang tidak dicentang dilewati.</div>
@endif

<x-import-report-notes :notes="$report->notes" />

<x-import-report-table :items="$report->items" :row-heading="$kind === \App\Enums\ImportKind::Karya || $kind === \App\Enums\ImportKind::Scholar ? 'Baris' : 'No.'" :title-heading="$kind === \App\Enums\ImportKind::Karya ? 'Judul' : 'Data'" />
@endsection
