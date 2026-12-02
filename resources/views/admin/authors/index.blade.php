@extends('layouts.dashboard')

@section('title', 'Penulis')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Penulis</h1>
    <a href="{{ route('admin.authors.create') }}" class="btn btn-lentera"><i class="bi bi-plus-lg me-1"></i>Tambah penulis</a>
</div>

@if ($errors->any())
    <div class="alert alert-warning">Filter tidak valid dan diabaikan.</div>
@endif

<form method="GET" action="{{ route('admin.authors.index') }}" class="row g-2 mb-3">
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
</form>

@if ($authors->isEmpty())
    <div class="text-center text-body-secondary py-5">
        <i class="bi bi-people fs-1"></i>
        <p class="mt-2 mb-0">Belum ada penulis yang cocok.</p>
    </div>
@else
    <p class="small text-body-secondary">{{ $authors->total() }} penulis</p>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Nama</th><th>Tipe</th><th>Afiliasi</th><th class="text-end">Karya</th><th></th></tr></thead>
            <tbody>
            @foreach ($authors as $author)
                <tr>
                    <td>{{ $author->full_name }}</td>
                    <td>{{ $author->type->label() }}</td>
                    <td>{{ $author->affiliation }}@if ($author->lecturerProfile?->faculty && $author->lecturerProfile->faculty->name !== $author->affiliation)<div class="small text-body-secondary">{{ $author->lecturerProfile->faculty->name }}</div>@endif</td>
                    <td class="text-end">{{ $author->works_count }}</td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.authors.edit', $author->id) }}"><i class="bi bi-pencil me-1"></i>Ubah</a>
                        @if ($author->works_count === 0)
                            <form method="POST" action="{{ route('admin.authors.destroy', $author->id) }}" class="d-inline" onsubmit="return confirm('Hapus penulis ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Hapus</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $authors->links('pagination::bootstrap-5') }}</div>
@endif
@endsection
