@extends('layouts.dashboard')

@section('title', 'Impor HKI & Buku')

@section('content')
<h1 class="h3 mb-1">Impor HKI &amp; Buku</h1>
<p class="text-body-secondary mb-3">Perbarui data HKI dan buku di MAESTRO langsung dari file ekspor SINTA.</p>

@if (session('success'))
    <div class="alert alert-success" role="alert">{{ session('success') }}</div>
@endif

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">Unggah file ekspor SINTA</div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.hki-buku.preview') }}" enctype="multipart/form-data">
                    @csrf
                    <label for="files" class="form-label">File Export Book dan/atau Export IPR (.xlsx, maks. 5 MB per file)</label>
                    <input type="file" id="files" name="files[]" accept=".xlsx,.csv" class="form-control mb-1" multiple required>
                    <div class="form-text mb-3">Boleh memilih beberapa file sekaligus, mis. <code>export_book_2026_...xlsx</code> dan <code>export_ipr_2026_...xlsx</code>. Jenis file dikenali otomatis dari kolomnya.</div>
                    <button type="submit" class="btn btn-lentera"><i class="bi bi-eye me-1"></i>Periksa dan pratinjau</button>
                </form>
                <p class="small text-body-secondary mt-3 mb-0">Tidak ada data yang disimpan pada tahap ini. Anda akan melihat hasil pemeriksaan dulu, lalu memutuskan mengimpor atau tidak.</p>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header">Cara kerja</div>
            <div class="card-body">
                <ol class="mb-3 ps-3">
                    <li>Unduh ekspor Book dan IPR dari SINTA, atau isi template di bawah.</li>
                    <li>Unggah file di sini dan periksa pratinjaunya.</li>
                    <li>Konfirmasi impor bila sudah sesuai.</li>
                </ol>
                <ul class="small text-body-secondary ps-3 mb-0">
                    <li>Kunci karya: ISBN (buku) atau nomor permohonan (HKI). Mengunggah ulang file yang sama tidak menggandakan data.</li>
                    <li>Dosen dikenali dari namanya di kolom penulis/inventor. Dosen yang sudah tertaut tidak pernah dilepas oleh impor ulang.</li>
                    <li>Karya yang tidak ada di file tidak dihapus. Hanya dilaporkan, dan hanya untuk jenis dan tahun yang sama dengan isi file.</li>
                    <li>HKI dan buku hanya dihitung jumlahnya di profil dosen MAESTRO; tidak tampil di katalog LENTERA.</li>
                </ul>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <a href="{{ route('admin.hki-buku.template', 'buku') }}" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i>Template Buku</a>
                    <a href="{{ route('admin.hki-buku.template', 'hki') }}" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i>Template HKI</a>
                </div>
                <p class="small text-body-secondary mt-2 mb-0">Template berformat sama dengan ekspor SINTA. Bila datanya dari SINTA, unggah saja ekspornya langsung. Aturan pengisian ada di sheet Petunjuk pada template.</p>
            </div>
        </div>
    </div>
</div>
@endsection
