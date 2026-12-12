@extends('layouts.dashboard')

@section('title', 'Impor massal')

@php
    $guides = [
        'karya' => [
            'Yang wajib: judul, tahun, jenis, fakultas, prodi, dan penulis.',
            'Baris dengan judul dan tahun yang sudah ada dilewati sebagai duplikat.',
            'Baris yang bermasalah dilewati; baris yang valid tetap masuk.',
            'Karya yang diimpor langsung tampil di situs publik.',
        ],
        'buku-hki' => [
            'Sheet Karya: kolom external_key, kind (BUKU atau HKI), year, title, detail, penulis_asli. Sheet work_contributors: pasangan external_key dan nama_dosen.',
            'external_key dibuat sendiri dan harus unik, mis. BUKU:ISBN atau HKI:nomor pencatatan. Impor ulang dengan kunci yang sama memperbarui karya, bukan menggandakannya.',
            'Dosen ditautkan lewat nama. Nama yang belum ada dibuat sebagai dosen tanpa profil; pratinjau menampilkan daftarnya.',
            'Impor tab Dosen lebih dulu supaya dosen penulisnya dikenali; kalau tidak, semuanya dibuat sebagai dosen tanpa profil.',
        ],
        'dosen' => [
            'Pakai ekspor SINTA (sheet "Export Authors", header di baris yang diawali NO). Template berisi kolom yang dibaca.',
            'Dosen dicocokkan lewat SINTA ID, lalu nama. Nama yang hanya mirip tidak digabung otomatis; pratinjau meminta Anda mencentang bila orangnya sama.',
            'NIDN, NUPTK, dan NRK tidak dibaca dan tidak disimpan.',
            'Profil yang sudah disembunyikan admin tidak dipublikasikan ulang oleh impor.',
        ],
        'statistik' => [
            'Pilih semua file ekspor sekaligus. Nama file harus berpola export_{scopus|google|wos}_publication_{tahun}_...xlsx.',
            'Yang disimpan hanya angka per sumber, tahun, dan kategori. Angka yang sudah ada untuk sumber dan tahun yang sama diganti.',
            'File yang tersebar di beberapa folder boleh diimpor bergantian; yang diganti hanya sumber dan tahun yang ada di file.',
            'Tidak ada template: gunakan file ekspor SINTA apa adanya. Untuk beberapa angka saja, pakai input manual.',
        ],
        'scholar' => [
            'File CSV dengan kolom sinta_id dan gs_url_atau_id (ID profil 12 karakter atau URL profil yang memuat ?user=ID).',
            'Dosen dicocokkan lewat SINTA ID. Satu ID Scholar tidak boleh dipakai dua dosen.',
            'Impor tab Dosen lebih dulu. Baris untuk SINTA ID yang belum ada di data dosen ditandai bermasalah.',
            'Pratinjau menandai ID yang akan menggantikan ID lama, supaya bisa diperiksa dulu.',
        ],
        'foto' => [
            'Nama tiap file = ID SINTA dosen, mis. 5979661.jpg. Format JPG, PNG, atau WEBP; folder di dalam ZIP tidak masalah.',
            'Foto otomatis dipotong persegi 400×400 dengan wajah di tengah. Paling rapi untuk foto studio berlatar polos.',
            'Foto yang sudah ada diganti dengan foto dari ZIP; pratinjau menandai mana yang foto baru dan mana yang mengganti.',
            'Impor tab Dosen lebih dulu. File dengan ID SINTA yang belum ada di data dosen ditandai bermasalah.',
        ],
    ];
    $accept = implode(',', array_map(fn ($extension) => '.'.$extension, $kind->extensions()));
    $readable = implode(' atau ', array_map(fn ($extension) => '.'.$extension, $kind->extensions()));
@endphp

@section('content')
<x-admin.page-header title="Impor massal" subtitle="Isi banyak data sekaligus dari file. Semua diperiksa lebih dulu, dan tidak ada yang disimpan sebelum Anda mengonfirmasi." icon="file-earmark-spreadsheet" />

<nav class="import-tabs" aria-label="Jenis data">
    @foreach ($kinds as $item)
        <a class="import-tab @if ($item === $kind) active @endif" href="{{ route('admin.import.index', ['jenis' => $item->value]) }}" @if ($item === $kind) aria-current="page" @endif>
            <i class="bi bi-{{ $item->icon() }}" aria-hidden="true"></i>{{ $item->shortLabel() }}
        </a>
    @endforeach
</nav>

@if ($errors->any())
    <div class="alert alert-danger d-flex align-items-start gap-2" role="alert">
        <i class="bi bi-exclamation-octagon-fill mt-1" aria-hidden="true"></i>
        <ul class="mb-0 ps-3">
            @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </div>
@endif

<p class="text-body-secondary">{{ $kind->description() }}</p>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><span class="panel-title"><i class="bi bi-{{ $kind->icon() }}"></i>Unggah file: {{ $kind->label() }}</span></div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.import.preview') }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="kind" value="{{ $kind->value }}">
                    <div class="upload-zone mb-3">
                        @if ($kind->acceptsMultipleFiles())
                            <label for="files" class="form-label">File ekspor {{ $readable }} <span class="form-hint fw-normal">(boleh lebih dari satu, maks. {{ intdiv($kind->maxKilobytes(), 1024) }} MB per file)</span></label>
                            <input type="file" id="files" name="files[]" accept="{{ $accept }}" class="form-control" multiple required>
                        @else
                            <label for="file" class="form-label">File {{ $readable }} <span class="form-hint fw-normal">(maks. {{ intdiv($kind->maxKilobytes(), 1024) }} MB)</span></label>
                            <input type="file" id="file" name="file" accept="{{ $accept }}" class="form-control" required>
                        @endif
                    </div>
                    @if ($kind === \App\Enums\ImportKind::Dosen)
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="include_excluded" name="include_excluded" value="1">
                            <label class="form-check-label" for="include_excluded">Ikut impor sheet "Tidak Masuk Daftar" sebagai profil tersembunyi</label>
                        </div>
                    @endif
                    <button type="submit" class="btn btn-lentera"><i class="bi bi-eye me-1"></i>Periksa dan pratinjau</button>
                </form>
                <p class="form-hint mt-3 mb-0"><i class="bi bi-shield-check me-1" aria-hidden="true"></i>Tidak ada data yang disimpan pada tahap ini. Anda akan melihat hasil pemeriksaan dulu, lalu memutuskan mengimpor atau tidak.</p>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><span class="panel-title"><i class="bi bi-list-check"></i>Cara kerja</span></div>
            <div class="card-body">
                <ol class="steps">
                    <li><span>{{ $kind->preparationStep() }}</span></li>
                    <li><span>Unggah file di sini dan periksa pratinjaunya.</span></li>
                    <li><span>Perbaiki file bila ada yang bermasalah, lalu konfirmasi impor.</span></li>
                </ol>
                <ul class="guide-list">
                    @foreach ($guides[$kind->value] as $line)<li>{{ $line }}</li>@endforeach
                </ul>
                <div class="d-flex flex-wrap gap-2">
                    @if ($kind->templateFile() !== null)
                        <a href="{{ route('admin.import.template', $kind->value) }}" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i>Unduh template</a>
                    @endif
                    <a href="{{ route($kind->manualRoute()) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil-square me-1"></i>{{ $kind->manualLabel() }}</a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
