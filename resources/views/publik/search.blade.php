@extends('layouts.public')

@section('title', 'Pencarian')

@php
    $f = $filters;
    $sel = fn (string $key, $value): bool => (string) ($f[$key] ?? '') === (string) $value;
    $topicGroups = $topics->groupBy(fn ($t) => $t->type->value);
@endphp

@push('head')
    <link href="{{ asset('css/maestro.css') }}" rel="stylesheet">
@endpush

@section('content')
<div class="container-fluid px-lg-5 py-4">
    <h1 class="h3 mb-3">Pencarian</h1>

    @if ($errors->any())
        <div class="alert alert-warning">Beberapa filter tidak valid dan diabaikan: {{ implode(' ', $errors->all()) }}</div>
    @endif

    <div class="row g-4">
        <aside class="col-lg-3">
            <button class="btn btn-outline-secondary w-100 d-lg-none mb-3" type="button" data-bs-toggle="collapse" data-bs-target="#filterPanel">
                <i class="bi bi-funnel me-1"></i>Filter
            </button>
            <form id="filterPanel" class="collapse d-lg-block card card-body" action="{{ route('search') }}" method="GET">
                <div class="mb-3">
                    <label for="q" class="form-label">Kata kunci</label>
                    <input type="search" id="q" name="q" class="form-control" value="{{ $f['q'] ?? '' }}" maxlength="100" placeholder="Judul, penulis, kata kunci">
                </div>
                <div class="mb-3">
                    <label for="faculty_id" class="form-label">Fakultas</label>
                    <select id="faculty_id" name="faculty_id" class="form-select">
                        <option value="">Semua</option>
                        @foreach ($faculties as $x)
                            <option value="{{ $x->id }}" @selected($sel('faculty_id', $x->id))>{{ $x->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label for="year" class="form-label">Tahun</label>
                    <select id="year" name="year" class="form-select">
                        <option value="">Semua</option>
                        @foreach ($years as $y)
                            <option value="{{ $y }}" @selected($sel('year', $y))>{{ $y }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label for="study_program_id" class="form-label">Program studi</label>
                    <select id="study_program_id" name="study_program_id" class="form-select">
                        <option value="">Semua</option>
                        @foreach ($studyPrograms as $facultyName => $programs)
                            <optgroup label="{{ $facultyName }}">
                                @foreach ($programs as $x)
                                    <option value="{{ $x->id }}" @selected($sel('study_program_id', $x->id))>{{ $x->name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label for="type" class="form-label">Tipe karya</label>
                    <select id="type" name="type" class="form-select">
                        <option value="">Semua</option>
                        <option value="RESEARCH" @selected($sel('type', 'RESEARCH'))>Penelitian</option>
                        <option value="PKM" @selected($sel('type', 'PKM'))>PkM</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="sdg" class="form-label">SDG</label>
                    <select id="sdg" name="sdg" class="form-select">
                        <option value="">Semua</option>
                        @foreach ($sdgs as $s)
                            <option value="{{ $s->number }}" @selected($sel('sdg', $s->number))>{{ $s->number }}. {{ $s->short_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label for="roadmap_topic_id" class="form-label">Topik roadmap</label>
                    <select id="roadmap_topic_id" name="roadmap_topic_id" class="form-select">
                        <option value="">Semua</option>
                        @foreach ($topicGroups as $group)
                            <optgroup label="{{ $group->first()->type->label() }}">
                                @foreach ($group as $t)
                                    <option value="{{ $t->id }}" @selected($sel('roadmap_topic_id', $t->id))>{{ $t->year }} {{ $t->code }}: {{ \Illuminate\Support\Str::limit($t->title, 55) }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label for="sort" class="form-label">Urutkan</label>
                    <select id="sort" name="sort" class="form-select">
                        <option value="latest" @selected($sel('sort', 'latest') || empty($f['sort']))>Terbaru</option>
                        <option value="downloads" @selected($sel('sort', 'downloads'))>Paling banyak diunduh</option>
                        <option value="oldest" @selected($sel('sort', 'oldest'))>Terlama</option>
                    </select>
                </div>
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-lentera"><i class="bi bi-search me-1"></i>Terapkan</button>
                    <a href="{{ route('search') }}" class="btn btn-outline-secondary">Atur ulang</a>
                </div>
            </form>
        </aside>

        <section class="col-lg-9">
            @if ($lecturers !== null && $lecturers['total'] > 0)
                <div class="d-flex justify-content-between align-items-baseline gap-2 mb-2">
                    <h2 class="h6 mb-0">{{ $lecturers['total'] }} dosen cocok</h2>
                    @if ($lecturers['total'] > $lecturers['items']->count())
                        <a class="small" href="{{ route('maestro.index', ['q' => $f['q']]) }}">Lihat semua di MAESTRO</a>
                    @endif
                </div>
                <div class="row row-cols-1 row-cols-md-2 g-2 mb-4">
                    @foreach ($lecturers['items'] as $lecturer)
                        <div class="col">
                            <a href="{{ route('maestro.show', $lecturer->slug) }}" class="card h-100 article-card text-decoration-none text-body">
                                <div class="card-body py-2 d-flex align-items-center gap-3">
                                    <x-lecturer-avatar :lecturer="$lecturer" />
                                    <div class="min-w-0">
                                        <div class="fw-semibold">{{ $lecturer->full_name }}</div>
                                        <div class="small text-body-secondary">{{ collect([$lecturer->academic_rank, $lecturer->studyProgram?->name])->filter()->implode(' · ') }}</div>
                                    </div>
                                </div>
                            </a>
                        </div>
                    @endforeach
                </div>
            @endif

            <p class="text-body-secondary">{{ $articles->total() }} karya ditemukan</p>
            @if ($articles->isEmpty())
                <div class="text-center text-body-secondary py-5">
                    <i class="bi bi-search fs-1"></i>
                    <p class="mt-2 mb-0">Tidak ada karya yang cocok. Coba ubah atau kurangi filter.</p>
                </div>
            @else
                <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-3 row-cols-xxl-4 g-3">
                    @foreach ($articles as $article)
                        <div class="col"><x-article-card :article="$article" /></div>
                    @endforeach
                </div>
                <div class="mt-4">{{ $articles->links('pagination::bootstrap-5') }}</div>
            @endif
        </section>
    </div>
</div>
@endsection
