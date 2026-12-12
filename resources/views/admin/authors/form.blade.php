@extends('layouts.dashboard')

@php($isEdit = $author !== null)

@section('title', $isEdit ? 'Ubah penulis' : 'Tambah penulis')

@section('content')
<x-admin.page-header :title="$isEdit ? 'Ubah penulis' : 'Tambah penulis'" :subtitle="$isEdit ? 'Perbarui identitas dan data dosen.' : 'Dosen yang punya data dosen bisa tampil di MAESTRO setelah profilnya diaktifkan.'" icon="people" />

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ $isEdit ? route('admin.authors.update', $author->id) : route('admin.authors.store') }}" class="form-shell" enctype="multipart/form-data">
    @csrf
    @if ($isEdit) @method('PUT') @endif
    <section class="form-section vstack gap-3">
    <h2 class="form-section-title"><i class="bi bi-person" aria-hidden="true"></i>Identitas</h2>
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
    </section>
    <section id="dosen-fields" class="form-section vstack gap-3">
        <h2 class="form-section-title"><i class="bi bi-person-badge" aria-hidden="true"></i>Data dosen <span class="form-hint fw-normal">(semua opsional)</span></h2>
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
        <p class="small text-body-secondary mb-0">Mengubah ID SINTA dosen yang sudah diimpor membuat impor berikutnya tidak lagi mengenalinya, jadi ubah hanya bila ID-nya memang keliru.</p>
        <div>
            <label for="bio" class="form-label">Bio singkat <span class="text-body-secondary small">(tampil di profil publik; maks. 2000 karakter)</span></label>
            <textarea id="bio" name="bio" rows="4" maxlength="2000" class="form-control">{{ old('bio', $author?->lecturerProfile?->bio) }}</textarea>
        </div>
        <div>
            <label for="photo" class="form-label">Foto <span class="text-body-secondary small">(JPG, PNG, atau WEBP, maks. 2 MB; otomatis dipotong persegi dengan wajah di tengah. Banyak foto sekaligus: Impor massal → Foto dosen)</span></label>
            @if ($author?->lecturerProfile?->photo_url)
                <div class="d-flex align-items-center gap-3 mb-2">
                    <img src="{{ asset($author->lecturerProfile->photo_url) }}" alt="Foto saat ini" class="rounded-circle" style="width: 64px; height: 64px; object-fit: cover;">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" id="remove_photo" name="remove_photo" value="1">
                        <label class="form-check-label" for="remove_photo">Hapus foto (kembali ke inisial)</label>
                    </div>
                </div>
            @endif
            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="form-control">
        </div>
        @php($metricGroups = [
                'SINTA' => ['sinta_score_overall' => 'Skor keseluruhan', 'sinta_score_3yr' => 'Skor 3 tahun'],
                'Scopus' => ['scopus_docs' => 'Dokumen', 'scopus_citations' => 'Sitasi', 'scopus_h_index' => 'h-index'],
                'Google Scholar' => ['gs_docs' => 'Dokumen', 'gs_citations' => 'Sitasi', 'gs_h_index' => 'h-index'],
                'Web of Science' => ['wos_docs' => 'Dokumen', 'wos_citations' => 'Sitasi', 'wos_h_index' => 'h-index'],
                'Garuda' => ['garuda_docs' => 'Dokumen'],
        ])
        <details @if ($errors->hasAny(array_merge(...array_map('array_keys', array_values($metricGroups))))) open @endif>
            <summary class="fw-semibold">Statistik indeks <span class="text-body-secondary small fw-normal">(opsional; untuk dosen yang tidak ada di SINTA)</span></summary>
            <p class="small text-body-secondary mt-2">Angka ini ditimpa oleh impor SINTA berikutnya bila dosen punya ID SINTA. Kosong berarti 0.</p>
            @foreach ($metricGroups as $group => $fields)
                <p class="small fw-semibold mt-3 mb-1">{{ $group }}</p>
                <div class="row g-2">
                    @foreach ($fields as $name => $label)
                        <div class="col-md-4">
                            <label for="{{ $name }}" class="form-label small mb-0">{{ $label }}</label>
                            <input type="number" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $author?->lecturerProfile?->{$name}) }}" min="0" @if (str_starts_with($name, 'sinta_score')) step="any" @endif class="form-control form-control-sm">
                        </div>
                    @endforeach
                </div>
            @endforeach
        </details>
    </section>
    @if ($isEdit && $author->lecturerProfile)
        <section class="form-section">
        <h2 class="form-section-title"><i class="bi bi-eye" aria-hidden="true"></i>Tampilan di situs</h2>
        <div class="form-check">
            <input type="checkbox" id="is_public" name="is_public" value="1" class="form-check-input" @checked(old('is_public', $author->lecturerProfile->is_public))>
            <label for="is_public" class="form-check-label">Tampilkan profil di MAESTRO</label>
        </div>
        </section>
    @elseif (! $isEdit)
        <p class="form-hint mt-3 mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Profil dosen baru tersembunyi. Aktifkan tampilannya lewat menu Ubah setelah disimpan.</p>
    @endif
    @if ($isEdit && $author->lecturerProfile?->sinta_id)
        <p class="form-hint mt-3 mb-0">SINTA ID {{ $author->lecturerProfile->sinta_id }}. Nama, gelar, prodi, dan statistik dosen ini ditimpa setiap impor SINTA.</p>
    @endif
    <div class="form-actions">
        <button type="submit" class="btn btn-lentera"><i class="bi bi-check-lg me-1"></i>Simpan</button>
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
