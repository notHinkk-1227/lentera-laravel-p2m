@extends('layouts.dashboard')

@section('title', 'Ubah program studi')

@section('content')
<x-admin.page-header title="Ubah program studi" icon="mortarboard" />

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ route('admin.programs.update', $program->id) }}" class="card card-body vstack gap-3" style="max-width: 640px;">
    @csrf
    @method('PUT')
    <div>
        <label for="faculty_id" class="form-label">Fakultas</label>
        <select id="faculty_id" name="faculty_id" class="form-select" required>
            @foreach ($faculties as $f)
                <option value="{{ $f->id }}" @selected((string) old('faculty_id', $program->faculty_id) === (string) $f->id)>{{ $f->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="name" class="form-label">Nama program studi</label>
        <input type="text" id="name" name="name" value="{{ old('name', $program->name) }}" maxlength="150" class="form-control" required>
    </div>
    <div class="form-actions">
        <button type="submit" class="btn btn-lentera">Simpan</button>
        <a href="{{ route('admin.programs.index') }}" class="btn btn-outline-secondary">Batal</a>
    </div>
</form>
@endsection
