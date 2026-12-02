@extends('layouts.dashboard')

@section('title', 'Hasil impor')

@section('content')
@php
    $items = array_values(array_filter($report->items, fn ($item) => $item['status'] !== 'ok'));
@endphp

<h1 class="h3 mb-1">Hasil impor</h1>
<p class="text-body-secondary">File: {{ $fileName }}</p>

<div class="alert alert-success">
    <strong>{{ $report->ok() }} karya</strong> berhasil diimpor dan sudah tampil di situs publik.
    @if ($report->duplicates() > 0) {{ $report->duplicates() }} duplikat dilewati.@endif
    @if ($report->errors() > 0) {{ $report->errors() }} baris bermasalah dilewati.@endif
</div>

<div class="d-flex gap-2 mb-4">
    <a href="{{ route('admin.articles.index') }}" class="btn btn-lentera">Lihat daftar karya</a>
    <a href="{{ route('admin.import.index') }}" class="btn btn-outline-secondary">Impor file lain</a>
</div>

@if ($items === [])
    <p class="text-body-secondary">Semua baris berhasil diimpor.</p>
@else
    <h2 class="h5">Baris yang dilewati</h2>
    <x-import-report-table :items="$items" />
@endif
@endsection
