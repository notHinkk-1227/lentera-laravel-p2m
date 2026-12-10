@extends('layouts.dashboard')

@section('title', 'Penulis')

@section('content')
<x-admin.page-header title="Penulis" subtitle="Dosen, mahasiswa, dan penulis eksternal. Profil dosen yang diaktifkan tampil di MAESTRO." icon="people" tone="brand">
    <a href="{{ route('admin.import.index', ['jenis' => 'dosen']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Impor dosen</a>
    <a href="{{ route('admin.authors.create') }}" class="btn btn-lentera"><i class="bi bi-plus-lg me-1"></i>Tambah penulis</a>
</x-admin.page-header>
@if ($errors->any())
    <div class="alert alert-warning">Filter tidak valid dan diabaikan.</div>
@endif

<form method="GET" action="{{ route('admin.authors.index') }}" class="filter-bar">
<div class="row g-2">
    <div class="col-md-6">
        <label for="q" class="visually-hidden">Cari nama</label>
        <input type="search" id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Cari nama penulis">
    </div>
    <div class="col-md-4">
        <label for="type" class="visually-hidden">Tipe</label>
        <select id="type" name="type" class="form-select">
            <option value="">Semua tipe</option>
            @foreach (['DOSEN' => 'Dosen', 'MAHASISWA' => 'Mahasiswa', 'EKSTERNAL' => 'Eksternal'] as $value => $label)
                <option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2 d-grid"><button type="submit" class="btn btn-outline-secondary"><i class="bi bi-search me-1"></i>Cari</button></div>
</div>
</form>

@if ($authors->isEmpty())
    <x-admin.empty-state icon="people" title="Belum ada penulis yang cocok">Ubah kata kunci atau filter, atau tambahkan penulis baru.</x-admin.empty-state>
@else
    <div class="list-meta"><span>{{ number_format($authors->total(), 0, ',', '.') }} penulis</span></div>
    <div class="table-card"><div class="table-responsive">
        <table class="table table-admin table-hover align-middle">
            <thead><tr><th>Nama</th><th>Tipe</th><th>Afiliasi</th><th class="text-end">Karya</th><th></th></tr></thead>
            <tbody>
            @foreach ($authors as $author)
                <tr>
                    <td class="cell-title">{{ $author->full_name }}</td>
                    <td><x-admin.tag :tone="match ($author->type->value) { 'DOSEN' => 'brand', 'MAHASISWA' => 'accent', default => 'muted' }">{{ $author->type->label() }}</x-admin.tag>@if ($author->lecturerProfile && ! $author->lecturerProfile->is_public)<x-admin.tag icon="eye-slash">Tersembunyi</x-admin.tag>@endif</td>
                    <td>{{ $author->affiliation }}@if ($author->lecturerProfile?->faculty && $author->lecturerProfile->faculty->name !== $author->affiliation)<div class="small text-body-secondary">{{ $author->lecturerProfile->faculty->name }}</div>@endif</td>
                    <td class="text-end">{{ $author->works_count }}</td>
                    <td class="text-end text-nowrap"><div class="row-actions">
                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.authors.edit', $author->id) }}"><i class="bi bi-pencil me-1"></i><span>Ubah</span></a>
                        @if ($author->works_count === 0)
                            <form method="POST" action="{{ route('admin.authors.destroy', $author->id) }}" class="d-inline" onsubmit="return confirm('Hapus penulis ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i><span>Hapus</span></button>
                            </form>
                        @endif
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>
    <div class="pager">{{ $authors->links('pagination::bootstrap-5') }}</div>
@endif
@endsection
