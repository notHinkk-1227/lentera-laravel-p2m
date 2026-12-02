@extends('layouts.dashboard')

@section('title', 'Fakultas')

@section('content')
<h1 class="h3 mb-3">Fakultas</h1>

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </div>
@endif

<div class="card mb-4">
    <div class="card-header">Tambah fakultas</div>
    <div class="card-body">
        <form method="POST" action="{{ route('admin.faculties.store') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-6">
                <label for="name" class="form-label">Nama fakultas</label>
                <input type="text" id="name" name="name" value="{{ old('name') }}" maxlength="150" class="form-control" required>
            </div>
            <div class="col-md-3">
                <label for="code" class="form-label">Singkatan <span class="text-body-secondary small">(opsional)</span></label>
                <input type="text" id="code" name="code" value="{{ old('code') }}" maxlength="30" class="form-control">
            </div>
            <div class="col-md-3 d-grid"><button type="submit" class="btn btn-lentera"><i class="bi bi-plus-lg me-1"></i>Tambah</button></div>
        </form>
    </div>
</div>

<div class="table-responsive">
    <table class="table align-middle">
        <thead><tr><th>Nama</th><th>Singkatan</th><th class="text-end">Prodi</th><th class="text-end">Penulis</th><th class="text-end">Karya</th><th></th></tr></thead>
        <tbody>
        @foreach ($faculties as $faculty)
            @php($dipakai = $faculty->study_programs_count + $faculty->lecturers_count + $faculty->works_count > 0)
            <tr>
                <td>{{ $faculty->name }}</td>
                <td>{{ $faculty->code }}</td>
                <td class="text-end">{{ $faculty->study_programs_count }}</td>
                <td class="text-end">{{ $faculty->lecturers_count }}</td>
                <td class="text-end">{{ $faculty->works_count }}</td>
                <td class="text-end text-nowrap">
                    <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.faculties.edit', $faculty->id) }}"><i class="bi bi-pencil me-1"></i>Ubah</a>
                    @unless ($dipakai)
                        <form method="POST" action="{{ route('admin.faculties.destroy', $faculty->id) }}" class="d-inline" onsubmit="return confirm('Hapus fakultas ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Hapus</button>
                        </form>
                    @endunless
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection
