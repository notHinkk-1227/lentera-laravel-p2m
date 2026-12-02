@extends('layouts.public')

@section('title', 'MAESTRO')

@push('head')
    <link href="{{ asset('css/maestro.css') }}" rel="stylesheet">
@endpush

@section('content')
<div class="container-fluid px-lg-5 py-4">
    <h1 class="h3 mb-1">MAESTRO</h1>
    <p class="text-body-secondary">{{ $lecturers->total() }} dosen Universitas Widyatama. Data indeks bersumber dari SINTA.</p>

    @if ($errors->any())
        <div class="alert alert-warning">Beberapa filter tidak valid dan diabaikan: {{ implode(' ', $errors->all()) }}</div>
    @endif

    @if ($publicationStats['years'] !== [])
        <details class="mb-4" id="publication-stats">
            <summary class="fw-semibold">Publikasi Universitas Widyatama per tahun</summary>
            <div class="table-responsive mt-2">
                <table class="table table-sm align-middle w-auto">
                    <thead>
                        <tr>
                            <th scope="col">Tahun</th>
                            @foreach (\App\Models\PublicationStat::SOURCES as $source => $label)
                                @if (isset($publicationStats['rows'][$source]))<th scope="col" class="text-end">{{ $label }}</th>@endif
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($publicationStats['years'] as $year)
                            <tr>
                                <th scope="row">{{ $year }}</th>
                                @foreach (\App\Models\PublicationStat::SOURCES as $source => $label)
                                    @if (isset($publicationStats['rows'][$source]))
                                        @php
                                            $cell = $publicationStats['rows'][$source][$year] ?? null;
                                        @endphp
                                        <td class="text-end">{{ $cell ? number_format($cell['documents'], 0, ',', '.') : '-' }}@if ($cell) <span class="text-body-secondary small">({{ number_format($cell['citations'], 0, ',', '.') }} sitasi)</span>@endif</td>
                                    @endif
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="small text-body-secondary mb-0">Jumlah judul unik per tahun terbit. Bersumber dari SINTA. @if ($publicationStats['updated']) Diperbarui {{ \Carbon\Carbon::parse($publicationStats['updated'])->translatedFormat('j F Y') }}. @endif Google Scholar memuat karya yang sama untuk beberapa dosen, jadi dihitung per judul.</p>
        </details>
    @endif

    <form method="GET" action="{{ route('maestro.index') }}" class="row g-2 mb-4">
        <div class="col-12 col-md">
            <label for="q" class="visually-hidden">Cari nama dosen</label>
            <input type="search" id="q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" class="form-control" placeholder="Cari nama dosen">
        </div>
        <div class="col-6 col-md-3">
            <label for="study_program_id" class="visually-hidden">Program studi</label>
            <select id="study_program_id" name="study_program_id" class="form-select">
                <option value="">Semua program studi</option>
                @foreach ($studyPrograms as $facultyName => $programs)
                    <optgroup label="{{ $facultyName }}">
                        @foreach ($programs as $program)
                            <option value="{{ $program->id }}" @selected((string) ($filters['study_program_id'] ?? '') === (string) $program->id)>{{ $program->name }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-3">
            <label for="sort" class="visually-hidden">Urutkan</label>
            <select id="sort" name="sort" class="form-select">
                @foreach (['hindex' => 'H-Index Scopus', 'citations' => 'Sitasi Scopus', 'score' => 'Skor SINTA', 'works' => 'Jumlah karya', 'name' => 'Nama A-Z'] as $key => $label)
                    <option value="{{ $key }}" @selected($sort === $key)>Urut: {{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-auto">
            <button type="submit" class="btn btn-lentera w-100"><i class="bi bi-search me-1"></i>Terapkan</button>
        </div>
    </form>

    <div class="row row-cols-1 row-cols-md-2 g-3">
        @forelse ($lecturers as $lecturer)
            <div class="col">
                <a href="{{ route('maestro.show', $lecturer->slug) }}" class="card h-100 article-card text-decoration-none text-body">
                    <div class="card-body">
                        <div class="d-flex align-items-start gap-3">
                            <x-lecturer-avatar :lecturer="$lecturer" />
                            <div class="flex-grow-1">
                                <div class="fw-semibold">{{ $lecturer->full_name }}</div>
                                <div class="small text-body-secondary">
                                    {{ collect([$lecturer->academic_rank, $lecturer->studyProgram?->name])->filter()->implode(' · ') ?: 'Data jabatan dan prodi belum tersedia' }}
                                </div>
                            </div>
                            <span class="badge badge-highlight flex-shrink-0">H-Index {{ $lecturer->scopus_h_index }}</span>
                        </div>
                        <div class="mt-3 small text-body-secondary d-flex flex-wrap column-gap-3">
                            <span><i class="bi bi-file-earmark-text me-1"></i>{{ $lecturer->scopus_docs }} dokumen Scopus</span>
                            <span><i class="bi bi-quote me-1"></i>{{ $lecturer->scopus_citations }} sitasi</span>
                            <span><i class="bi bi-journal-text me-1"></i>{{ $lecturer->works_count }} karya</span>
                            <span><i class="bi bi-award me-1"></i>{{ $lecturer->hki_count }} HKI</span>
                            <span><i class="bi bi-book me-1"></i>{{ $lecturer->books_count }} buku</span>
                        </div>
                    </div>
                </a>
            </div>
        @empty
            <div class="col-12 text-center text-body-secondary py-5">
                <i class="bi bi-search fs-1"></i>
                <p class="mt-2 mb-0">Tidak ada dosen yang cocok dengan pencarian.</p>
            </div>
        @endforelse
    </div>

    <div class="mt-4">{{ $lecturers->links('pagination::bootstrap-5') }}</div>
</div>
@endsection
