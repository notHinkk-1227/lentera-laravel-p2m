@extends('layouts.dashboard')

@php($isEdit = $work !== null)

@section('title', $isEdit ? 'Ubah buku/HKI' : 'Tambah buku/HKI')

@section('content')
<x-admin.page-header :title="$isEdit ? 'Ubah buku/HKI' : 'Tambah buku/HKI'" subtitle="Dosen penulis harus sudah ada di menu Penulis, supaya tidak terbentuk penulis ganda." icon="book" tone="accent" />

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ $isEdit ? route('admin.book-hki.update', $work->id) : route('admin.book-hki.store') }}" class="form-shell">
    @csrf
    @if ($isEdit) @method('PUT') @endif
    <section class="form-section vstack gap-3">
    <h2 class="form-section-title"><i class="bi bi-journal-bookmark" aria-hidden="true"></i>Data karya</h2>
    <div class="row g-3">
        <div class="col-md-8">
            <label for="type" class="form-label">Jenis</label>
            <select id="type" name="type" class="form-select" required>
                @foreach (['BUKU' => 'Buku', 'HKI' => 'HKI'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('type', $work?->type?->value ?? 'BUKU') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label for="year" class="form-label">Tahun</label>
            <input type="number" id="year" name="year" value="{{ old('year', $work?->year) }}" min="1990" max="{{ (int) date('Y') + 1 }}" class="form-control" required>
        </div>
    </div>
    <div>
        <label for="title" class="form-label">Judul</label>
        <input type="text" id="title" name="title" value="{{ old('title', $work?->title) }}" maxlength="500" class="form-control" required>
    </div>
    <div>
        <label for="detail" class="form-label">Keterangan <span class="text-body-secondary small">(opsional; mis. jenis buku dan penerbit, atau jenis ciptaan HKI)</span></label>
        <textarea id="detail" name="detail" rows="2" maxlength="2000" class="form-control">{{ old('detail', $work?->detail) }}</textarea>
    </div>
    </section>
    <section class="form-section vstack gap-3">
    <h2 class="form-section-title"><i class="bi bi-people" aria-hidden="true"></i>Penulis</h2>
    <div>
        <label for="lecturers" class="form-label">Dosen penulis <span class="text-body-secondary small">(satu nama per baris, persis seperti di menu Penulis)</span></label>
        <textarea id="lecturers" name="lecturers" rows="3" maxlength="3000" class="form-control">{{ old('lecturers', $lecturerNames) }}</textarea>
        <div class="form-text">Nama yang belum ada ditolak. Tambahkan dulu di menu Penulis agar tidak terbentuk penulis ganda.</div>
    </div>
    <div>
        <label for="authors_text" class="form-label">Penulis sebagaimana tercantum <span class="text-body-secondary small">(opsional; bebas ditulis, mis. termasuk penulis luar kampus)</span></label>
        <textarea id="authors_text" name="authors_text" rows="2" maxlength="2000" class="form-control">{{ old('authors_text', $work?->authors_text) }}</textarea>
    </div>
    </section>
    @if ($isEdit && $work->external_key)
        <p class="form-hint mt-3 mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Kunci impor: {{ $work->external_key }}. Judul dan tahun bisa ditimpa bila file yang sama diimpor ulang dari SINTA.</p>
    @endif
    <div class="form-actions">
        <button type="submit" class="btn btn-lentera"><i class="bi bi-check-lg me-1"></i>Simpan</button>
        <a href="{{ route('admin.book-hki.index') }}" class="btn btn-outline-secondary">Batal</a>
    </div>
</form>
@endsection
