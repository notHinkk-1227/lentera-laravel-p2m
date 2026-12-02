@extends('layouts.dashboard')

@section('title', 'Dasbor admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Dasbor</h1>
    <div class="d-flex gap-2">
        <a href="{{ route('admin.import.index') }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Impor massal</a>
        <a href="{{ route('admin.articles.create') }}" class="btn btn-lentera"><i class="bi bi-plus-lg me-1"></i>Tambah karya</a>
    </div>
</div>

<div class="row row-cols-1 row-cols-sm-3 g-3 mb-4">
    @foreach ([
        ['Total karya', $summary['total'], 'journal-text'],
        ['Penelitian', $summary['research'], 'search'],
        ['PkM', $summary['pkm'], 'people'],
    ] as [$label, $value, $icon])
        <div class="col">
            <div class="card h-100">
                <div class="card-body">
                    <p class="text-body-secondary small mb-1"><i class="bi bi-{{ $icon }} me-1"></i>{{ $label }}</p>
                    <p class="display-6 mb-0">{{ $value }}</p>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card">
    <div class="card-header">Karya terbaru</div>
    @if ($recent->isEmpty())
        <div class="card-body text-center text-body-secondary py-5">
            <i class="bi bi-journal-plus fs-1"></i>
            <p class="mt-2 mb-0">Belum ada karya.</p>
        </div>
    @else
        <div class="list-group list-group-flush">
            @foreach ($recent as $article)
                <a class="list-group-item list-group-item-action" href="{{ route('admin.articles.edit', $article->id) }}">
                    <div>{{ $article->title }}</div>
                    <div class="small text-body-secondary">{{ $article->type->label() }} &middot; {{ $article->year }}</div>
                </a>
            @endforeach
        </div>
    @endif
</div>
@endsection
