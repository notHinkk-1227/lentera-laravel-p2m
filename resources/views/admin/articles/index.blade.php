@extends('layouts.dashboard')

@section('title', 'Karya')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Karya</h1>
    <a href="{{ route('admin.articles.create') }}" class="btn btn-lentera"><i class="bi bi-plus-lg me-1"></i>Tambah karya</a>
</div>

@if ($errors->any())
    <div class="alert alert-warning">Filter tidak valid dan diabaikan.</div>
@endif

<form method="GET" action="{{ route('admin.articles.index') }}" class="row g-2 mb-3">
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
</form>

@if ($articles->isEmpty())
    <div class="text-center text-body-secondary py-5">
        <i class="bi bi-journal-x fs-1"></i>
        <p class="mt-2 mb-0">Belum ada karya yang cocok.</p>
    </div>
@else
    <p class="small text-body-secondary">{{ $articles->total() }} karya</p>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr><th class="col-title">Judul</th><th>Jenis</th><th class="col-faculty">Fakultas dan prodi</th><th>Tahun</th><th></th></tr>
            </thead>
            <tbody>
            @foreach ($articles as $article)
                <tr>
                    <td>
                        {{ $article->title }}
                        @if ($article->venue)<div class="small text-body-secondary">{{ $article->venue }}</div>@endif
                    </td>
                    <td>{{ $article->type->label() }}</td>
                    <td>{{ $article->faculty?->name }}<div class="small text-body-secondary">{{ $article->studyProgram?->name }}</div></td>
                    <td>{{ $article->year }}</td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('articles.show', $article->id) }}"><i class="bi bi-eye me-1"></i>Lihat</a>
                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.articles.edit', $article->id) }}"><i class="bi bi-pencil me-1"></i>Ubah</a>
                        <form method="POST" action="{{ route('admin.articles.destroy', $article->id) }}" class="d-inline" onsubmit="return confirm('Hapus karya ini? Tindakan ini tidak bisa dibatalkan.')">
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
    <div class="mt-3">{{ $articles->links('pagination::bootstrap-5') }}</div>
@endif
@endsection
