@extends('layouts.dashboard')

@section('title', 'Statistik publikasi')

@section('content')
<x-admin.page-header title="Statistik publikasi" subtitle="Angka publikasi universitas per sumber, tahun, dan kategori." icon="bar-chart" tone="accent">
    <a href="{{ route('admin.import.index', ['jenis' => 'statistik']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Impor dari file SINTA</a>
    <a href="{{ route('admin.publication-stats.create') }}" class="btn btn-lentera"><i class="bi bi-plus-lg me-1"></i>Tambah</a>
</x-admin.page-header>
@if ($errors->any())
    <div class="alert alert-warning">Filter tidak valid dan diabaikan.</div>
@endif

<form method="GET" action="{{ route('admin.publication-stats.index') }}" class="filter-bar">
<div class="row g-2">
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
</div>
</form>

@if ($stats->isEmpty())
    <x-admin.empty-state icon="bar-chart" tone="accent" title="Belum ada angka statistik">Impor dari file ekspor SINTA, atau tambahkan satu baris secara manual.</x-admin.empty-state>
@else
    <div class="list-meta"><span>{{ number_format($stats->total(), 0, ',', '.') }} baris</span><span>Kategori ALL = total tahun itu, yang tampil di MAESTRO.</span></div>
    <div class="table-card"><div class="table-responsive">
        <table class="table table-admin table-hover align-middle">
            <thead><tr><th>Sumber</th><th>Tahun</th><th>Kategori</th><th class="text-end">Karya</th><th class="text-end">Baris ekspor</th><th class="text-end">Sitasi</th><th></th></tr></thead>
            <tbody>
            @foreach ($stats as $stat)
                <tr>
                    <td>{{ \App\Models\PublicationStat::SOURCES[$stat->source] ?? $stat->source }}</td>
                    <td>{{ $stat->year }}</td>
                    <td><x-admin.tag :tone="$stat->category === 'ALL' ? 'brand' : 'muted'">{{ $stat->category }}</x-admin.tag></td>
                    <td class="text-end">{{ number_format($stat->documents, 0, ',', '.') }}</td>
                    <td class="text-end">{{ number_format($stat->rows_exported, 0, ',', '.') }}</td>
                    <td class="text-end">{{ number_format($stat->citations, 0, ',', '.') }}</td>
                    <td class="text-end text-nowrap"><div class="row-actions">
                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.publication-stats.edit', $stat->id) }}"><i class="bi bi-pencil me-1"></i><span>Ubah</span></a>
                        <form method="POST" action="{{ route('admin.publication-stats.destroy', $stat->id) }}" class="d-inline" onsubmit="return confirm('Hapus angka ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i><span>Hapus</span></button>
                        </form>
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>
    <div class="pager">{{ $stats->links('pagination::bootstrap-5') }}</div>
@endif
@endsection
