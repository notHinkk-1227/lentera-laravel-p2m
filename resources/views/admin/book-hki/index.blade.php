@extends('layouts.dashboard')

@section('title', 'Buku & HKI')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Buku &amp; HKI</h1>
    <div class="d-flex gap-2">
        <a href="{{ route('admin.import.index', ['jenis' => 'buku-hki']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Impor banyak</a>
        <a href="{{ route('admin.book-hki.create') }}" class="btn btn-lentera"><i class="bi bi-plus-lg me-1"></i>Tambah</a>
    </div>
</div>

@if ($errors->any())
    <div class="alert alert-warning">Filter tidak valid dan diabaikan.</div>
@endif

<form method="GET" action="{{ route('admin.book-hki.index') }}" class="row g-2 mb-3">
    <div class="col-md-6">
        <label for="q" class="visually-hidden">Cari judul</label>
        <input type="search" id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Cari judul buku atau HKI">
    </div>
    <div class="col-md-4">
        <label for="kind" class="visually-hidden">Jenis</label>
        <select id="kind" name="kind" class="form-select">
            <option value="">Semua jenis</option>
            <option value="BUKU" @selected(($filters['kind'] ?? '') === 'BUKU')>Buku</option>
            <option value="HKI" @selected(($filters['kind'] ?? '') === 'HKI')>HKI</option>
        </select>
    </div>
    <div class="col-md-2 d-grid"><button type="submit" class="btn btn-outline-secondary"><i class="bi bi-search me-1"></i>Cari</button></div>
</form>

@if ($items->isEmpty())
    <div class="text-center text-body-secondary py-5">
        <i class="bi bi-book fs-1"></i>
        <p class="mt-2 mb-0">Belum ada buku atau HKI yang cocok.</p>
    </div>
@else
    <p class="small text-body-secondary">{{ $items->total() }} data. Buku dan HKI tampil sebagai daftar di profil dosen.</p>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr><th>Judul</th><th>Jenis</th><th>Tahun</th><th>Dosen</th><th>Sumber</th><th></th></tr>
            </thead>
            <tbody>
            @foreach ($items as $item)
                <tr>
                    <td>
                        {{ $item->title }}
                        @if ($item->detail)<div class="small text-body-secondary">{{ \Illuminate\Support\Str::limit($item->detail, 90) }}</div>@endif
                    </td>
                    <td>{{ $item->type->label() }}</td>
                    <td>{{ $item->year }}</td>
                    <td class="small">{{ $item->authors->isEmpty() ? '-' : \Illuminate\Support\Str::limit($item->authors->pluck('name')->implode(', '), 80) }}</td>
                    <td class="small">{{ match ($item->source) { \App\Enums\WorkSource::Manual => 'Manual', \App\Enums\WorkSource::Sinta => 'SINTA', default => 'Excel' } }}</td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.book-hki.edit', $item->id) }}"><i class="bi bi-pencil me-1"></i>Ubah</a>
                        <form method="POST" action="{{ route('admin.book-hki.destroy', $item->id) }}" class="d-inline" onsubmit="return confirm('Hapus data ini? Bila berasal dari impor, ia akan muncul lagi saat file yang sama diimpor ulang.')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Hapus</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $items->links('pagination::bootstrap-5') }}</div>
@endif
@endsection
