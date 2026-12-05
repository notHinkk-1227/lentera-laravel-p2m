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
    <div id="dosen-fields" class="vstack gap-3">
        <hr class="my-0">
        <p class="fw-semibold mb-0">Data dosen <span class="text-body-secondary small fw-normal">(semua opsional)</span></p>
        <div class="row g-3">
            <div class="col-md-6">
                <label for="sinta_id" class="form-label">ID SINTA</label>
                <input type="text" id="sinta_id" name="sinta_id" value="{{ old('sinta_id', $author?->lecturerProfile?->sinta_id) }}" maxlength="20" inputmode="numeric" class="form-control">
            </div>
            <div class="col-md-6">
                <label for="scopus_author_id" class="form-label">ID penulis Scopus</label>
                <input type="text" id="scopus_author_id" name="scopus_author_id" value="{{ old('scopus_author_id', $author?->lecturerProfile?->scopus_author_id) }}" maxlength="50" inputmode="numeric" class="form-control">
            </div>
        </div>
        <div>
            <label for="scholar_id" class="form-label">ID Google Scholar <span class="text-body-secondary small">(ID 12 karakter, atau tempel URL profilnya)</span></label>
            <input type="text" id="scholar_id" name="scholar_id" value="{{ old('scholar_id', $author?->lecturerProfile?->scholar_id) }}" maxlength="300" class="form-control">
        </div>
        <div class="row g-3">
            <div class="col-md-8">
                <label for="academic_rank" class="form-label">Jabatan fungsional</label>
                <input type="text" id="academic_rank" name="academic_rank" value="{{ old('academic_rank', $author?->lecturerProfile?->academic_rank) }}" maxlength="100" class="form-control" placeholder="mis. Lektor">
            </div>
            <div class="col-md-4">
                <label for="education" class="form-label">Pendidikan terakhir</label>
                <input type="text" id="education" name="education" value="{{ old('education', $author?->lecturerProfile?->education) }}" maxlength="30" class="form-control" placeholder="mis. S3">
            </div>
        </div>
        <p class="small text-body-secondary mb-0">Statistik indeks (skor SINTA, h-index, dan sebagainya) diisi lewat impor SINTA. Mengubah ID SINTA dosen yang sudah diimpor membuat impor berikutnya tidak lagi mengenalinya, jadi ubah hanya bila ID-nya memang keliru.</p>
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

<script>
    (function () {
        var type = document.getElementById('type');
        var fields = document.getElementById('dosen-fields');
        function toggle() { fields.classList.toggle('d-none', type.value !== 'DOSEN'); }
        type.addEventListener('change', toggle);
        toggle();
    })();
</script>
@endsection
