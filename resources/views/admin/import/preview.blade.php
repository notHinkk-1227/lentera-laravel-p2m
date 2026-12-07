@extends('layouts.dashboard')

@section('title', 'Pratinjau impor')

@section('content')
<x-admin.page-header :title="'Pratinjau impor: '.$kind->label()" :subtitle="'File: '.$fileName.'. Belum ada data yang disimpan.'" :icon="$kind->icon()" />

<div class="report-stats">
    @foreach ([
        ['Total baris', $report->total(), 'list-ol', 'muted'],
        ['Siap diimpor', $report->ok(), 'check-circle', 'success'],
        ['Dilewati', $report->duplicates(), 'skip-forward', 'muted'],
        ['Perlu diperiksa', $report->reviews(), 'question-circle', 'accent'],
        ['Bermasalah', $report->errors(), 'exclamation-triangle', 'danger'],
    ] as [$label, $value, $icon, $tone])
        <div class="stat-tile tone-{{ $tone }}">
            <span class="tile-icon" aria-hidden="true"><i class="bi bi-{{ $icon }}"></i></span>
            <span><span class="stat-value">{{ number_format($value, 0, ',', '.') }}</span><span class="stat-label">{{ $label }}</span></span>
        </div>
    @endforeach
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

<div class="table-card"><x-import-report-table :items="$report->items" :row-heading="$kind === \App\Enums\ImportKind::Karya || $kind === \App\Enums\ImportKind::Scholar ? 'Baris' : 'No.'" :title-heading="$kind === \App\Enums\ImportKind::Karya ? 'Judul' : 'Data'" /></div>
@endsection
