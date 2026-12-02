@extends('layouts.public')

@section('title', 'LENTERA')

@section('content')
<div class="container-fluid px-lg-5 py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
            <h1 class="h3 mb-1">LENTERA</h1>
            <p class="text-body-secondary">{{ $publishedCount }} karya penelitian dan pengabdian Universitas Widyatama.</p>
        </div>
        <a href="{{ route('search') }}" class="btn btn-outline-secondary"><i class="bi bi-funnel me-1"></i>Semua karya dan filter</a>
    </div>

    @if ($faculties->isNotEmpty())
        <div class="d-flex flex-wrap gap-2 mb-4">
            @foreach ($faculties as $faculty)
                <a class="pill badge rounded-pill text-bg-secondary" href="{{ route('search', ['faculty_id' => $faculty->id]) }}">{{ $faculty->name }}</a>
            @endforeach
        </div>
    @endif

    @if ($latest->isEmpty())
        <div class="text-center text-body-secondary py-5">
            <i class="bi bi-journal-x fs-1"></i>
            <p class="mt-2 mb-0">Belum ada karya terbit.</p>
        </div>
    @else
        <h2 class="h4 mb-3">Terbaru</h2>
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xxl-5 g-3">
            @foreach ($latest as $article)
                <div class="col"><x-article-card :article="$article" /></div>
            @endforeach
        </div>

        <h2 class="h4 mt-5 mb-3">Paling banyak diunduh</h2>
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xxl-5 g-3">
            @foreach ($mostDownloaded as $article)
                <div class="col"><x-article-card :article="$article" /></div>
            @endforeach
        </div>
    @endif
</div>
@endsection
