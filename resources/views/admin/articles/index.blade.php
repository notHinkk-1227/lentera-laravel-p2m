@extends('layouts.dashboard')

@section('title', 'Karya')

@section('content')
<x-admin.page-header title="Karya" subtitle="Penelitian dan PkM yang tampil di katalog publik." icon="journal-text" tone="brand">
    <a href="{{ route('admin.import.index') }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Impor massal</a>
    <a href="{{ route('admin.articles.create') }}" class="btn btn-lentera"><i class="bi bi-plus-lg me-1"></i>Tambah karya</a>
</x-admin.page-header>
@if ($errors->any())
    <div class="alert alert-warning">Filter tidak valid dan diabaikan.</div>
@endif

<form method="GET" action="{{ route('admin.articles.index') }}" class="filter-bar">
<div class="row g-2">
    <div class="col-md-5">
        <label for="q" class="visually-hidden">Cari judul</label>
        <input type="search" id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Cari judul karya">
    </div>
    <div class="col-md-2">
        <label for="type" class="visually-hidden">Jenis</label>
        <select id="type" name="type" class="form-select">
            <option value="">Semua jenis</option>
            <option value="RESEARCH" @selected(($filters['type'] ?? '') === 'RESEARCH')>Penelitian</option>
            <option value="PKM" @selected(($filters['type'] ?? '') === 'PKM')>PkM</option>
        </select>
    </div>
    <div class="col-md-3">
        <label for="faculty_id" class="visually-hidden">Fakultas</label>
        <select id="faculty_id" name="faculty_id" class="form-select">
            <option value="">Semua fakultas</option>
            @foreach ($faculties as $f)
                <option value="{{ $f->id }}" @selected((string) ($filters['faculty_id'] ?? '') === (string) $f->id)>{{ $f->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2 d-grid"><button type="submit" class="btn btn-outline-secondary"><i class="bi bi-search me-1"></i>Cari</button></div>
</div>
</form>

@if ($articles->isEmpty())
    <x-admin.empty-state icon="journal-x" title="Belum ada karya yang cocok">Ubah kata kunci atau filter, atau tambahkan karya baru.</x-admin.empty-state>
@else
    <div class="list-meta"><span>{{ number_format($articles->total(), 0, ',', '.') }} karya</span></div>
    <div class="table-card"><div class="table-responsive">
        <table class="table table-admin table-hover align-middle">
            <thead>
                <tr><th class="col-title">Judul</th><th>Jenis</th><th class="col-faculty">Fakultas dan prodi</th><th>Tahun</th><th></th></tr>
            </thead>
            <tbody>
            @foreach ($articles as $article)
                <tr>
                    <td class="cell-title">
                        {{ $article->title }}
                        @if ($article->venue)<div class="small text-body-secondary">{{ $article->venue }}</div>@endif
                    </td>
                    <td><x-admin.tag :tone="$article->type->value === 'PKM' ? 'accent' : 'brand'">{{ $article->type->label() }}</x-admin.tag></td>
                    <td>{{ $article->faculty?->name }}<div class="small text-body-secondary">{{ $article->studyProgram?->name }}</div></td>
                    <td>{{ $article->year }}</td>
                    <td class="text-end text-nowrap"><div class="row-actions">
                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('articles.show', $article->id) }}"><i class="bi bi-eye me-1"></i><span>Lihat</span></a>
                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.articles.edit', $article->id) }}"><i class="bi bi-pencil me-1"></i><span>Ubah</span></a>
                        <form method="POST" action="{{ route('admin.articles.destroy', $article->id) }}" class="d-inline" onsubmit="return confirm('Hapus karya ini? Tindakan ini tidak bisa dibatalkan.')">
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
    <div class="pager">{{ $articles->links('pagination::bootstrap-5') }}</div>
@endif
@endsection
