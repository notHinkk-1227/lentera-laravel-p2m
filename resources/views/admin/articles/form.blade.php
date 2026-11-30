@extends('layouts.dashboard')

@php
    $isEdit = $article !== null;
    $v = fn (string $key) => old($key, $initial[$key] ?? '');
    $arr = fn (string $key): array => array_map('strval', (array) old($key, $initial[$key] ?? []));
    $type = $v('type');

    // Data awal untuk JavaScript (kata kunci dan baris penulis), memulihkan isian saat validasi gagal.
    $oldAuthors = old('authors');
    if (is_array($oldAuthors)) {
        $rows = array_values($oldAuthors);
        $corrPos = array_search((string) old('corresponding'), array_map('strval', array_keys($oldAuthors)), true);
        $corrPos = $corrPos === false ? 0 : $corrPos;
    } else {
        $rows = $initial['authors'];
        $corrPos = (int) $initial['corresponding'];
    }
    $typeLabels = ['DOSEN' => 'Dosen', 'MAHASISWA' => 'Mahasiswa', 'EKSTERNAL' => 'Eksternal'];
    $jsData = [
        'keywords' => array_values((array) old('keywords', $initial['keywords'])),
        'authors' => array_map(fn ($r) => [
            'author_id' => $r['author_id'] ?? null,
            'name' => $r['name'] ?? '',
            'type' => $r['type'] ?? '',
            'type_label' => $typeLabels[$r['type'] ?? ''] ?? ($r['type'] ?? ''),
            'affiliation' => $r['affiliation'] ?? '',
        ], $rows),
        'corresponding' => $corrPos,
        'searchUrl' => route('admin.authors.search'),
    ];
@endphp

@section('title', $isEdit ? 'Ubah karya' : 'Tambah karya')

@section('content')
<h1 class="h3 mb-1">{{ $isEdit ? 'Ubah karya' : 'Tambah karya' }}</h1>
<p class="text-body-secondary">Karya yang disimpan langsung tampil di situs publik. Yang wajib diisi: judul, tahun, jenis, fakultas, prodi, dan minimal satu penulis.</p>

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <strong>Periksa kembali isian Anda:</strong>
        <ul class="mb-0">
            @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ $action }}" id="article-form" novalidate>
    @csrf
    @if ($isEdit) @method('PUT') @endif

    {{-- 1. Informasi --}}
    <div class="card mb-4"><div class="card-header">1. Informasi karya</div><div class="card-body row g-3">
        <div class="col-12">
            <label for="title" class="form-label">Judul</label>
            <input type="text" id="title" name="title" value="{{ $v('title') }}" class="form-control @error('title') is-invalid @enderror" required>
        </div>
        <div class="col-12">
            <label for="abstract" class="form-label">Abstrak <span class="text-body-secondary small">(opsional)</span></label>
            <textarea id="abstract" name="abstract" rows="6" class="form-control @error('abstract') is-invalid @enderror">{{ $v('abstract') }}</textarea>
        </div>
        <div class="col-md-3">
            <label for="year" class="form-label">Tahun</label>
            <input type="number" id="year" name="year" min="1990" max="{{ $maxYear }}" value="{{ $v('year') }}" class="form-control @error('year') is-invalid @enderror" required>
        </div>
        <div class="col-md-9">
            <span class="form-label d-block">Jenis karya</span>
            <div class="btn-group" role="group" aria-label="Jenis karya">
                <input type="radio" class="btn-check" name="type" id="type-research" value="RESEARCH" @checked($type === 'RESEARCH')>
                <label class="btn btn-outline-secondary" for="type-research">Penelitian</label>
                <input type="radio" class="btn-check" name="type" id="type-pkm" value="PKM" @checked($type === 'PKM')>
                <label class="btn btn-outline-secondary" for="type-pkm">PkM</label>
                <input type="radio" class="btn-check" name="type" id="type-hki" value="HKI" @checked($type === 'HKI')>
                <label class="btn btn-outline-secondary" for="type-hki">HKI</label>
                <input type="radio" class="btn-check" name="type" id="type-buku" value="BUKU" @checked($type === 'BUKU')>
                <label class="btn btn-outline-secondary" for="type-buku">Buku</label>
            </div>
        </div>
        <div class="col-md-6">
            <label for="faculty_id" class="form-label">Fakultas <span class="text-body-secondary small">(wajib bersama prodi untuk penelitian dan PkM)</span></label>
            <select id="faculty_id" name="faculty_id" class="form-select @error('faculty_id') is-invalid @enderror">
                <option value="">Pilih fakultas…</option>
                @foreach ($faculties as $f)
                    <option value="{{ $f->id }}" @selected((string) $v('faculty_id') === (string) $f->id)>{{ $f->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-6">
            <label for="study_program_id" class="form-label">Program studi</label>
            <select id="study_program_id" name="study_program_id" class="form-select @error('study_program_id') is-invalid @enderror">
                <option value="">Pilih program studi…</option>
                @foreach ($programs as $p)
                    <option value="{{ $p->id }}" data-faculty="{{ $p->faculty_id }}" @selected((string) $v('study_program_id') === (string) $p->id)>{{ $p->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-7">
            <label for="venue" class="form-label">Nama jurnal / penerbit <span class="text-body-secondary small">(opsional)</span></label>
            <input type="text" id="venue" name="venue" value="{{ $v('venue') }}" maxlength="255" class="form-control @error('venue') is-invalid @enderror">
        </div>
        <div class="col-md-5">
            <label for="venue_classification" class="form-label">Klasifikasi jurnal <span class="text-body-secondary small">(opsional)</span></label>
            <input type="text" id="venue_classification" name="venue_classification" value="{{ $v('venue_classification') }}" maxlength="120" list="klasifikasi-saran" class="form-control @error('venue_classification') is-invalid @enderror">
            <datalist id="klasifikasi-saran">
                <option value="Jurnal Internasional"></option>
                <option value="Jurnal Internasional Terindeks Scopus Q1"></option>
                <option value="Jurnal Internasional Terindeks Scopus Q2"></option>
                <option value="Jurnal Internasional Terindeks Scopus Q3"></option>
                <option value="Jurnal Internasional Terindeks Scopus Q4"></option>
                <option value="Jurnal Nasional Terakreditasi SINTA 1"></option>
                <option value="Jurnal Nasional Terakreditasi SINTA 2"></option>
                <option value="Jurnal Nasional Terakreditasi SINTA 3"></option>
                <option value="Jurnal Nasional Terakreditasi SINTA 4"></option>
                <option value="Jurnal Nasional Terakreditasi SINTA 5"></option>
                <option value="Jurnal Nasional Terakreditasi SINTA 6"></option>
                <option value="Jurnal Nasional"></option>
                <option value="Prosiding"></option>
            </datalist>
        </div>
    </div></div>

    {{-- 2. Klasifikasi --}}
    <div class="card mb-4"><div class="card-header">2. Klasifikasi <span class="text-body-secondary small">(semua opsional)</span></div><div class="card-body row g-4">
        <div class="col-12">
            <span class="form-label d-block">SDG</span>
            <div class="border rounded p-2" style="max-height: 200px; overflow-y: auto;">
                @foreach ($sdgs as $s)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="sdg_numbers[]" id="sdg-{{ $s->number }}" value="{{ $s->number }}" @checked(in_array((string) $s->number, $arr('sdg_numbers'), true))>
                        <label class="form-check-label" for="sdg-{{ $s->number }}">{{ $s->number }}. {{ $s->name }}</label>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Penelitian --}}
        <div class="col-12" data-type-section="RESEARCH">
            <label for="topic-research" class="form-label">Topik roadmap penelitian</label>
            <select id="topic-research" name="roadmap_topic_id" class="form-select">
                <option value="">Tanpa topik roadmap</option>
                @foreach ($researchTopics->groupBy(fn ($t) => $t->stream?->name) as $streamName => $group)
                    <optgroup label="{{ $streamName }}">
                        @foreach ($group as $t)
                            <option value="{{ $t->id }}" data-stream="{{ $t->research_stream_id }}" @selected((string) $v('roadmap_topic_id') === (string) $t->id)>{{ $t->year }} {{ $t->code }}: {{ $t->title }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            <span class="form-label d-block mt-3">Tema penelitian <span class="text-body-secondary small">(sesuai spesialisasi topik)</span></span>
            <p class="small text-body-secondary mb-1" id="themes-hint">Pilih topik roadmap terlebih dahulu untuk memilih tema.</p>
            <div class="row row-cols-1 row-cols-md-2 g-1">
                @foreach ($themes as $th)
                    <div class="col" data-theme-streams="{{ implode(',', $themeStreams[$th->id] ?? []) }}">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="theme_ids[]" id="theme-{{ $th->id }}" value="{{ $th->id }}" @checked(in_array((string) $th->id, $arr('theme_ids'), true))>
                            <label class="form-check-label" for="theme-{{ $th->id }}">{{ $th->name }}</label>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- PkM --}}
        <div class="col-12" data-type-section="PKM">
            <div class="row g-3">
                <div class="col-12">
                    <label for="topic-pkm" class="form-label">Topik roadmap PkM</label>
                    <select id="topic-pkm" name="roadmap_topic_id" class="form-select">
                        <option value="">Tanpa topik roadmap</option>
                        @foreach ($pkmTopics as $t)
                            <option value="{{ $t->id }}" @selected((string) $v('roadmap_topic_id') === (string) $t->id)>{{ $t->year }} {{ $t->code }}: {{ $t->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-6">
                    <span class="form-label d-block">Bidang fokus PkM</span>
                    @foreach ($focusAreas as $fa)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="pkm_focus_area_ids[]" id="fa-{{ $fa->id }}" value="{{ $fa->id }}" @checked(in_array((string) $fa->id, $arr('pkm_focus_area_ids'), true))>
                            <label class="form-check-label" for="fa-{{ $fa->id }}">{{ $fa->name }}</label>
                        </div>
                    @endforeach
                </div>
                <div class="col-lg-6">
                    <label for="region" class="form-label">Wilayah</label>
                    <select id="region" name="region" class="form-select">
                        <option value="">Tidak diisi</option>
                        @foreach ($regions as $r)
                            <option value="{{ $r->value }}" @selected($v('region') === $r->value)>{{ $r->label() }}</option>
                        @endforeach
                    </select>
                    <label for="partner" class="form-label mt-3">Mitra <span class="text-body-secondary small">(opsional)</span></label>
                    <input type="text" id="partner" name="partner" value="{{ $v('partner') }}" class="form-control" maxlength="255">
                    <label for="source_research_id" class="form-label mt-3">Tindak lanjut riset <span class="text-body-secondary small">(opsional)</span></label>
                    <select id="source_research_id" name="source_research_id" class="form-select">
                        <option value="">Tidak terkait riset</option>
                        @foreach ($researchOptions as $o)
                            <option value="{{ $o->id }}" @selected((string) $v('source_research_id') === (string) $o->id)>{{ \Illuminate\Support\Str::limit($o->title, 80) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div></div>

    {{-- 3. Kata kunci --}}
    <div class="card mb-4"><div class="card-header">3. Kata kunci <span class="text-body-secondary small">(opsional)</span></div><div class="card-body">
        <label for="kw-input" class="form-label">Ketik kata kunci lalu tekan Enter <span class="text-body-secondary small">(maksimal 15)</span></label>
        <input type="text" id="kw-input" class="form-control" maxlength="100" autocomplete="off">
        <div id="kw-chips" class="d-flex flex-wrap gap-2 mt-2"></div>
    </div></div>

    {{-- 4. Penulis --}}
    <div class="card mb-4"><div class="card-header">4. Penulis <span class="text-body-secondary small">(urutan tampil sesuai daftar; pilih satu penulis korespondensi)</span></div><div class="card-body">
        <div id="authors-list" class="list-group mb-3"></div>

        <div class="row g-3">
            <div class="col-lg-6">
                <label for="author-search" class="form-label">Cari penulis terdaftar</label>
                <input type="search" id="author-search" class="form-control" placeholder="Ketik minimal 2 huruf…" autocomplete="off">
                <div id="author-results" class="list-group mt-1"></div>
            </div>
            <div class="col-lg-6">
                <span class="form-label d-block">Atau tambah penulis baru</span>
                <div class="row g-2">
                    <div class="col-sm-6"><input type="text" id="ext-name" class="form-control" placeholder="Nama" maxlength="150" aria-label="Nama penulis baru"></div>
                    <div class="col-sm-6">
                        <select id="ext-type" class="form-select" aria-label="Tipe penulis baru">
                            @foreach ($authorTypes as $at)
                                <option value="{{ $at->value }}">{{ $at->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-8"><input type="text" id="ext-aff" class="form-control" placeholder="Afiliasi (opsional)" maxlength="190" aria-label="Afiliasi penulis baru"></div>
                    <div class="col-sm-4"><button type="button" id="ext-add" class="btn btn-outline-secondary w-100"><i class="bi bi-plus-lg me-1"></i>Tambah</button></div>
                </div>
            </div>
        </div>
    </div></div>

    {{-- 5. Tautan --}}
    <div class="card mb-4"><div class="card-header">5. Tautan <span class="text-body-secondary small">(semua opsional; hanya http/https)</span></div><div class="card-body row g-3">
        <div class="col-12">
            <label for="download_url" class="form-label">Tautan sumber <span class="text-body-secondary small">(LENTERA tidak menyimpan berkas, hanya menaut ke situs asal)</span></label>
            <input type="url" id="download_url" name="download_url" value="{{ $v('download_url') }}" class="form-control @error('download_url') is-invalid @enderror" placeholder="https://…">
        </div>
        <div class="col-12"><label for="detail" class="form-label">Keterangan <span class="text-body-secondary small">(opsional; mis. penerbit buku, status HKI, skema)</span></label><input type="text" id="detail" name="detail" value="{{ $v('detail') }}" maxlength="2000" class="form-control @error('detail') is-invalid @enderror"></div>
        <div class="col-md-6"><label for="doi" class="form-label">DOI</label><input type="text" id="doi" name="doi" value="{{ $v('doi') }}" class="form-control @error('doi') is-invalid @enderror" placeholder="10.1234/contoh"></div>
        <div class="col-md-6"><label for="scopus_url" class="form-label">Scopus</label><input type="url" id="scopus_url" name="scopus_url" value="{{ $v('scopus_url') }}" class="form-control @error('scopus_url') is-invalid @enderror" placeholder="https://…"></div>
        <div class="col-md-6"><label for="scholar_url" class="form-label">Google Scholar</label><input type="url" id="scholar_url" name="scholar_url" value="{{ $v('scholar_url') }}" class="form-control @error('scholar_url') is-invalid @enderror" placeholder="https://…"></div>
        <div class="col-md-6"><label for="sinta_url" class="form-label">SINTA</label><input type="url" id="sinta_url" name="sinta_url" value="{{ $v('sinta_url') }}" class="form-control @error('sinta_url') is-invalid @enderror" placeholder="https://…"></div>
    </div></div>

    <div class="d-flex gap-2 mb-5">
        <button type="submit" class="btn btn-lentera"><i class="bi bi-check-lg me-1"></i>{{ $isEdit ? 'Simpan perubahan' : 'Simpan karya' }}</button>
        <a href="{{ route('admin.articles.index') }}" class="btn btn-outline-secondary">Batal</a>
    </div>

    {{-- JSON aman di dalam <script>: karakter < > & ' " dinetralkan agar "</script>" tidak bisa menutup tag. --}}
    <script type="application/json" id="form-data">{!! json_encode($jsData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
</form>
@endsection

@push('scripts')
    <script src="{{ asset('js/article-form.js') }}"></script>
@endpush
