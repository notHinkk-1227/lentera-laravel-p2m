@extends('layouts.dashboard')

@section('title', 'Hasil impor')

@section('content')
@php
    $items = array_values(array_filter($report->items, fn ($item) => $item['status'] !== 'ok'));
@endphp

<x-admin.page-header :title="'Hasil impor: '.$kind->label()" :subtitle="'File: '.$fileName" :icon="$kind->icon()" />

<div class="alert alert-success d-flex align-items-start gap-2"><i class="bi bi-check-circle-fill mt-1" aria-hidden="true"></i><div>
    <strong>{{ $report->ok() }} {{ $kind->unit() }}</strong> berhasil diimpor.
    @if ($report->duplicates() > 0) {{ $report->duplicates() }} baris dilewati.@endif
    @if ($report->reviews() > 0) {{ $report->reviews() }} baris perlu diperiksa dan tidak disimpan.@endif
    @if ($report->errors() > 0) {{ $report->errors() }} baris bermasalah dilewati.@endif
</div></div>

<div class="d-flex gap-2 mb-4">
    <a href="{{ route($kind->resultRoute()) }}" class="btn btn-lentera">Lihat datanya</a>
    <a href="{{ route('admin.import.index', ['jenis' => $kind->value]) }}" class="btn btn-outline-secondary">Impor file lain</a>
</div>

<x-import-report-notes :notes="$report->notes" />

@if ($items === [])
    <p class="text-body-secondary">Semua baris berhasil diimpor.</p>
@else
    <h2 class="h6 fw-semibold mb-2">Baris yang dilewati atau perlu diperiksa</h2>
    <div class="table-card"><x-import-report-table :items="$items" :row-heading="$kind === \App\Enums\ImportKind::Karya || $kind === \App\Enums\ImportKind::Scholar ? 'Baris' : 'No.'" :title-heading="$kind === \App\Enums\ImportKind::Karya ? 'Judul' : 'Data'" /></div>
@endif
@endsection
