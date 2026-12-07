@extends('layouts.dashboard')

@section('title', 'Statistik publikasi')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Statistik publikasi</h1>
    <div class="d-flex gap-2">
        <a href="{{ route('admin.import.index', ['jenis' => 'statistik']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Impor dari file SINTA</a>
        <a href="{{ route('admin.publication-stats.create') }}" class="btn btn-lentera"><i class="bi bi-plus-lg me-1"></i>Tambah</a>
    </div>
</div>

@if ($errors->any())
    <div class="alert alert-warning">Filter tidak valid dan diabaikan.</div>
@endif

<form method="GET" action="{{ route('admin.publication-stats.index') }}" class="row g-2 mb-3">
    <div class="col-md-5">
        <label for="source" class="visually-hidden">Sumber</label>
        <select id="source" name="source" class="form-select">
            <option value="">Semua sumber</option>
            @foreach (\App\Models\PublicationStat::SOURCES as $value => $label)
                <option value="{{ $value }}" @selected(($filters['source'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-5">
        <label for="year" class="visually-hidden">Tahun</label>
        <input type="number" id="year" name="year" value="{{ $filters['year'] ?? '' }}" class="form-control" placeholder="Tahun">
    </div>
    <div class="col-md-2 d-grid"><button type="submit" class="btn btn-outline-secondary"><i class="bi bi-search me-1"></i>Cari</button></div>
</form>

@if ($stats->isEmpty())
    <div class="text-center text-body-secondary py-5">
        <i class="bi bi-bar-chart fs-1"></i>
        <p class="mt-2 mb-0">Belum ada angka statistik yang cocok.</p>
    </div>
@else
    <p class="small text-body-secondary">{{ $stats->total() }} baris. Baris berkategori ALL adalah total tahun itu dan yang tampil di halaman MAESTRO.</p>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Sumber</th><th>Tahun</th><th>Kategori</th><th class="text-end">Karya</th><th class="text-end">Baris ekspor</th><th class="text-end">Sitasi</th><th></th></tr></thead>
            <tbody>
            @foreach ($stats as $stat)
                <tr>
                    <td>{{ \App\Models\PublicationStat::SOURCES[$stat->source] ?? $stat->source }}</td>
                    <td>{{ $stat->year }}</td>
                    <td>{{ $stat->category }}</td>
                    <td class="text-end">{{ number_format($stat->documents, 0, ',', '.') }}</td>
                    <td class="text-end">{{ number_format($stat->rows_exported, 0, ',', '.') }}</td>
                    <td class="text-end">{{ number_format($stat->citations, 0, ',', '.') }}</td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.publication-stats.edit', $stat->id) }}"><i class="bi bi-pencil me-1"></i>Ubah</a>
                        <form method="POST" action="{{ route('admin.publication-stats.destroy', $stat->id) }}" class="d-inline" onsubmit="return confirm('Hapus angka ini?')">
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
    <div class="mt-3">{{ $stats->links('pagination::bootstrap-5') }}</div>
@endif
@endsection
