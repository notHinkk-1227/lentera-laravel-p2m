@extends('layouts.dashboard')

@section('title', 'Impor massal')

@section('content')
<h1 class="h3 mb-3">Impor massal karya</h1>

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
            <div class="card-header">Unggah file</div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.import.preview') }}" enctype="multipart/form-data">
                    @csrf
                    <label for="file" class="form-label">File Excel (.xlsx) atau CSV (maks. 5 MB)</label>
                    <input type="file" id="file" name="file" accept=".xlsx,.csv" class="form-control mb-3" required>
                    <button type="submit" class="btn btn-lentera"><i class="bi bi-eye me-1"></i>Periksa dan pratinjau</button>
                </form>
                <p class="small text-body-secondary mt-3 mb-0">Tidak ada data yang disimpan pada tahap ini. Anda akan melihat hasil pemeriksaan tiap baris dulu, lalu memutuskan mengimpor atau tidak.</p>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header">Cara kerja</div>
            <div class="card-body">
                <ol class="mb-3 ps-3">
                    <li>Unduh template, isi satu baris per karya.</li>
                    <li>Unggah file di sini dan periksa pratinjaunya.</li>
                    <li>Perbaiki baris yang bermasalah (bila perlu), lalu konfirmasi impor.</li>
                </ol>
                <ul class="small text-body-secondary ps-3">
                    <li>Yang wajib: judul, tahun, jenis, fakultas, prodi, dan penulis.</li>
                    <li>Baris dengan judul dan tahun yang sudah ada dilewati sebagai duplikat.</li>
                    <li>Baris yang bermasalah dilewati; baris yang valid tetap masuk.</li>
                    <li>Karya yang diimpor langsung tampil di situs publik.</li>
                </ul>
                <a href="{{ route('admin.import.template') }}" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i>Unduh template</a>
            </div>
        </div>
    </div>
</div>
@endsection
