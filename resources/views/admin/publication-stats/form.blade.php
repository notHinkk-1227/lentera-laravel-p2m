@extends('layouts.dashboard')

@php($isEdit = $stat !== null)

@section('title', $isEdit ? 'Ubah angka statistik' : 'Tambah angka statistik')

@section('content')
<x-admin.page-header :title="$isEdit ? 'Ubah angka statistik' : 'Tambah angka statistik'" subtitle="Satu baris per sumber, tahun, dan kategori." icon="bar-chart" tone="accent" />

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ $isEdit ? route('admin.publication-stats.update', $stat->id) : route('admin.publication-stats.store') }}" class="form-shell">
    @csrf
    @if ($isEdit) @method('PUT') @endif
    <section class="form-section vstack gap-3">
    <h2 class="form-section-title"><i class="bi bi-funnel" aria-hidden="true"></i>Sumber dan periode</h2>
    <div class="row g-3">
        <div class="col-md-6">
            <label for="source" class="form-label">Sumber</label>
            <select id="source" name="source" class="form-select" required>
                @foreach (\App\Models\PublicationStat::SOURCES as $value => $label)
                    <option value="{{ $value }}" @selected(old('source', $stat?->source) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label for="year" class="form-label">Tahun</label>
            <input type="number" id="year" name="year" value="{{ old('year', $stat?->year) }}" min="1990" max="{{ (int) date('Y') + 1 }}" class="form-control" required>
        </div>
        <div class="col-md-3">
            <label for="category" class="form-label">Kategori</label>
            <input type="text" id="category" name="category" value="{{ old('category', $stat?->category ?? 'ALL') }}" maxlength="20" class="form-control">
        </div>
    </div>
    <p class="form-hint mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>ALL = total seluruh publikasi pada tahun itu (yang ditampilkan di MAESTRO). Kategori lain: kuartil Scopus (Q1 sampai Q4), akreditasi SINTA (S1 sampai S6), CORE untuk WOS, atau "-" bila tanpa kategori.</p>
    </section>
    <section class="form-section vstack gap-3">
    <h2 class="form-section-title"><i class="bi bi-123" aria-hidden="true"></i>Angka</h2>
    <div class="row g-3">
        <div class="col-md-4">
            <label for="documents" class="form-label">Jumlah karya</label>
            <input type="number" id="documents" name="documents" value="{{ old('documents', $stat?->documents) }}" min="0" class="form-control" required>
        </div>
        <div class="col-md-4">
            <label for="rows_exported" class="form-label">Baris di file ekspor <span class="text-body-secondary small">(opsional)</span></label>
            <input type="number" id="rows_exported" name="rows_exported" value="{{ old('rows_exported', $stat?->rows_exported) }}" min="0" class="form-control">
        </div>
        <div class="col-md-4">
            <label for="citations" class="form-label">Sitasi <span class="text-body-secondary small">(opsional)</span></label>
            <input type="number" id="citations" name="citations" value="{{ old('citations', $stat?->citations) }}" min="0" class="form-control">
        </div>
    </div>
    </section>
    <div class="form-actions">
        <button type="submit" class="btn btn-lentera"><i class="bi bi-check-lg me-1"></i>Simpan</button>
        <a href="{{ route('admin.publication-stats.index') }}" class="btn btn-outline-secondary">Batal</a>
    </div>
</form>
@endsection
