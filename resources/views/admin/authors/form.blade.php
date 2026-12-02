@extends('layouts.dashboard')

@php($isEdit = $author !== null)

@section('title', $isEdit ? 'Ubah penulis' : 'Tambah penulis')

@section('content')
<h1 class="h3 mb-3">{{ $isEdit ? 'Ubah penulis' : 'Tambah penulis' }}</h1>

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ $isEdit ? route('admin.authors.update', $author->id) : route('admin.authors.store') }}" class="card card-body vstack gap-3" style="max-width: 760px;">
    @csrf
    @if ($isEdit) @method('PUT') @endif
    <div>
        <label for="name" class="form-label">Nama</label>
        <input type="text" id="name" name="name" value="{{ old('name', $author?->name) }}" maxlength="150" class="form-control" required>
    </div>
    <div class="row g-3">
        <div class="col-md-12">
            <label for="type" class="form-label">Tipe</label>
            <select id="type" name="type" class="form-select" required>
                @foreach ($types as $t)
                    <option value="{{ $t->value }}" @selected(old('type', $author?->type?->value ?? 'DOSEN') === $t->value)>{{ $t->label() }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div>
        <label for="study_program_id" class="form-label">Program studi <span class="text-body-secondary small">(opsional; fakultas mengikuti prodi)</span></label>
        <select id="study_program_id" name="study_program_id" class="form-select">
            <option value="">Tidak diisi</option>
            @foreach ($studyPrograms as $facultyName => $programs)
                <optgroup label="{{ $facultyName }}">
                    @foreach ($programs as $program)
                        <option value="{{ $program->id }}" @selected((string) old('study_program_id', $author?->lecturerProfile?->study_program_id) === (string) $program->id)>{{ $program->name }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
    </div>
    <div>
        <label for="affiliation" class="form-label">Afiliasi <span class="text-body-secondary small">(opsional)</span></label>
        <input type="text" id="affiliation" name="affiliation" value="{{ old('affiliation', $author?->affiliation) }}" maxlength="190" class="form-control">
    </div>
    <div class="row g-3">
        <div class="col-md-4">
            <label for="title_prefix" class="form-label">Gelar depan <span class="text-body-secondary small">(opsional)</span></label>
            <input type="text" id="title_prefix" name="title_prefix" value="{{ old('title_prefix', $author?->lecturerProfile?->title_prefix) }}" maxlength="30" class="form-control">
        </div>
        <div class="col-md-8">
            <label for="title_suffix" class="form-label">Gelar belakang <span class="text-body-secondary small">(opsional)</span></label>
            <input type="text" id="title_suffix" name="title_suffix" value="{{ old('title_suffix', $author?->lecturerProfile?->title_suffix) }}" maxlength="100" class="form-control">
        </div>
    </div>
    @if ($isEdit && $author->lecturerProfile)
        <div class="form-check">
            <input type="checkbox" id="is_public" name="is_public" value="1" class="form-check-input" @checked(old('is_public', $author->lecturerProfile->is_public))>
            <label for="is_public" class="form-check-label">Tampilkan profil di MAESTRO</label>
        </div>
    @endif
    @if ($isEdit && $author->lecturerProfile?->sinta_id)
        <p class="small text-body-secondary mb-0">SINTA ID {{ $author->lecturerProfile->sinta_id }}. Nama, gelar, prodi, dan statistik dosen ini ditimpa setiap impor SINTA.</p>
    @endif
    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-lentera">Simpan</button>
        <a href="{{ route('admin.authors.index') }}" class="btn btn-outline-secondary">Batal</a>
    </div>
</form>
@endsection
