@extends('layouts.dashboard')

@section('title', 'Dasbor admin')

@php
    $quickAdd = [
        ['Karya', 'Penelitian dan PkM', 'journal-text', 'brand', route('admin.articles.create'), route('admin.import.index')],
        ['Buku & HKI', 'Buku dan HKI', 'book', 'accent', route('admin.book-hki.create'), route('admin.import.index', ['jenis' => 'buku-hki'])],
        ['Dosen', 'Profil, ID SINTA, dan statistik', 'person-badge', 'brand', route('admin.authors.create'), route('admin.import.index', ['jenis' => 'dosen'])],
        ['Statistik publikasi', 'Angka per sumber dan tahun', 'bar-chart', 'accent', route('admin.publication-stats.create'), route('admin.import.index', ['jenis' => 'statistik'])],
    ];
    $percent = fn (int $part, int $whole): int => $whole === 0 ? 0 : (int) round($part / $whole * 100);
@endphp

@section('content')
<section class="welcome">
    <div>
        <h1>Halo, {{ auth()->user()->name }}</h1>
        <p>Kelola karya, dosen, dan statistik riset Universitas Widyatama. Isi satu per satu lewat formulir, atau banyak sekaligus lewat impor file.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.articles.create') }}" class="btn btn-light"><i class="bi bi-plus-lg me-1"></i>Tambah karya</a>
        <a href="{{ route('admin.import.index') }}" class="btn btn-outline-light"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Impor massal</a>
    </div>
</section>

<div class="row row-cols-2 row-cols-lg-5 g-3 mb-4">
    @foreach ([
        ['Total karya', $summary['total'], 'journal-text', 'brand', route('admin.articles.index')],
        ['Penelitian', $summary['research'], 'search', 'brand', route('admin.articles.index', ['type' => 'RESEARCH'])],
        ['PkM', $summary['pkm'], 'people', 'accent', route('admin.articles.index', ['type' => 'PKM'])],
        ['Buku & HKI', $summary['books_hki'], 'book', 'accent', route('admin.book-hki.index')],
        ['Dosen tampil', $lecturers['public'], 'person-badge', 'brand', route('admin.authors.index', ['type' => 'DOSEN'])],
    ] as [$label, $value, $icon, $tone, $url])
        <div class="col">
            <a href="{{ $url }}" class="stat-tile tone-{{ $tone }}">
                <span class="tile-icon" aria-hidden="true"><i class="bi bi-{{ $icon }}"></i></span>
                <span><span class="stat-value">{{ number_format($value, 0, ',', '.') }}</span><span class="stat-label">{{ $label }}</span></span>
            </a>
        </div>
    @endforeach
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span class="panel-title"><i class="bi bi-clock-history"></i>Karya terbaru</span>
                <a href="{{ route('admin.articles.index') }}" class="small">Lihat semua</a>
            </div>
            @if ($recent->isEmpty())
                <div class="card-body">
                    <x-admin.empty-state icon="journal-plus" title="Belum ada karya">Tambahkan karya pertama lewat formulir atau impor file.</x-admin.empty-state>
                </div>
            @else
                <div class="list-group list-group-flush">
                    @foreach ($recent as $article)
                        <a class="recent-item text-decoration-none text-reset" href="{{ route('admin.articles.edit', $article->id) }}">
                            <x-admin.tag :tone="$article->type->value === 'PKM' ? 'accent' : 'brand'">{{ $article->type->label() }}</x-admin.tag>
                            <span class="flex-grow-1 min-w-0 text-truncate">{{ $article->title }}</span>
                            <span class="small text-body-secondary">{{ $article->year }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="col-lg-5 d-flex flex-column gap-4">
        <div class="card">
            <div class="card-header"><span class="panel-title"><i class="bi bi-plus-square"></i>Tambah data</span></div>
            @foreach ($quickAdd as [$name, $hint, $icon, $tone, $manual, $bulk])
                <div class="quick-add">
                    <div class="quick-add-main">
                        <span class="tile-icon tone-{{ $tone }}" aria-hidden="true"><i class="bi bi-{{ $icon }}"></i></span>
                        <div class="min-w-0"><div class="quick-add-name">{{ $name }}</div><div class="quick-add-hint">{{ $hint }}</div></div>
                    </div>
                    <div class="row-actions">
                        <a href="{{ $manual }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-pencil-square me-1"></i><span>Manual</span></a>
                        <a href="{{ $bulk }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-arrow-up me-1"></i><span>Impor</span></a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card">
            <div class="card-header"><span class="panel-title"><i class="bi bi-person-check"></i>Kelengkapan profil dosen</span></div>
            <div class="card-body">
                @if ($lecturers['public'] === 0)
                    <p class="small text-body-secondary mb-0">Belum ada dosen yang tampil di MAESTRO. Impor data dosen dari SINTA atau tambahkan satu per satu, lalu aktifkan tampilannya.</p>
                @else
                    @foreach ([['Punya foto', $lecturers['with_photo']], ['Punya bio', $lecturers['with_bio']]] as [$label, $count])
                        <div class="@unless ($loop->last) mb-3 @endunless">
                            <div class="d-flex justify-content-between small mb-1"><span>{{ $label }}</span><span class="text-body-secondary">{{ $count }} dari {{ $lecturers['public'] }} dosen tampil</span></div>
                            <div class="meter" role="progressbar" aria-label="{{ $label }}" aria-valuenow="{{ $percent($count, $lecturers['public']) }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $percent($count, $lecturers['public']) }}%"></span></div>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
