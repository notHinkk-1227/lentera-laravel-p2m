@extends('layouts.dashboard')

@section('title', 'Program studi')

@section('content')
<x-admin.page-header title="Program studi" subtitle="Data master program studi per fakultas. Yang masih dipakai dosen atau karya tidak bisa dihapus." icon="mortarboard" />

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </div>
@endif

<div class="card mb-4">
    <div class="card-header"><span class="panel-title"><i class="bi bi-plus-square"></i>Tambah program studi</span></div>
    <div class="card-body">
        <form method="POST" action="{{ route('admin.programs.store') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-4">
                <label for="faculty_id" class="form-label">Fakultas</label>
                <select id="faculty_id" name="faculty_id" class="form-select" required>
                    <option value="">Pilih fakultas…</option>
                    @foreach ($faculties as $f)
                        <option value="{{ $f->id }}" @selected((string) old('faculty_id') === (string) $f->id)>{{ $f->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-5">
                <label for="name" class="form-label">Nama program studi</label>
                <input type="text" id="name" name="name" value="{{ old('name') }}" maxlength="150" class="form-control" required>
            </div>
            <div class="col-md-3 d-grid"><button type="submit" class="btn btn-lentera"><i class="bi bi-plus-lg me-1"></i>Tambah</button></div>
        </form>
    </div>
</div>

@foreach ($programs as $facultyName => $items)
    <h2 class="h6 fw-semibold mt-4 mb-2 d-flex align-items-center gap-2"><i class="bi bi-building text-body-secondary" aria-hidden="true"></i>{{ $facultyName }}</h2>
    <div class="table-card"><div class="table-responsive">
        <table class="table table-admin table-hover align-middle table-fixed">
            <thead><tr><th>Program studi</th><th class="text-end col-count">Karya</th><th class="text-end col-count">Dosen</th><th class="col-actions"></th></tr></thead>
            <tbody>
            @foreach ($items as $program)
                <tr>
                    <td>{{ $program->name }}</td>
                    <td class="text-end">{{ $program->works_count }}</td>
                    <td class="text-end">{{ $program->lecturers_count }}</td>
                    <td class="text-end text-nowrap"><div class="row-actions">
                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.programs.edit', $program->id) }}"><i class="bi bi-pencil me-1"></i><span>Ubah</span></a>
                        @if ($program->works_count + $program->lecturers_count === 0)
                            <form method="POST" action="{{ route('admin.programs.destroy', $program->id) }}" class="d-inline" onsubmit="return confirm('Hapus program studi ini?')">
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
@endforeach
@endsection
