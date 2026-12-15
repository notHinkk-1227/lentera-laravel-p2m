@props(['heading' => true])
@php
    // Teks yang dibuat JavaScript, diterjemahkan di sini. Bentuk "tunggal|jamak" dan ":count" diolah skripnya.
    $messages = [
        'selected' => __(':count dipilih'),
        'loadFailedTitle' => __('Gagal memuat rekomendasi'),
        'loadFailedText' => __('Muat ulang halaman, lalu coba lagi.'),
        'matched' => __(':count dosen cocok'),
        'recommendation' => __('Rekomendasi'),
        'sortedByMatch' => __('Urut kecocokan'),
        'noTopicTitle' => __('Belum ada SDG dipilih'),
        'noTopicText' => __('Pilih SDG di samping atau ketik kata kunci.'),
        'noMatchTitle' => __('Belum ada yang cocok'),
        'noMatchText' => __('Tambah SDG, kurangi kata kunci, atau pilih semua program studi.'),
        'collaborated' => __('Pernah berkolaborasi'),
        'scopusDocs' => __(':count dokumen Scopus'),
        'citations' => __(':count sitasi'),
        'matchedWorks' => __(':matched dari :count karya cocok'),
        'lecturers' => __(':count dosen'),
        'noWorksYet' => __('belum ada karya'),
        'showLess' => __('Tampilkan lebih sedikit'),
        'showTop' => __('Lihat :count teratas'),
    ];
@endphp
<div class="card mt-3 rm-card" id="riset-match"
     data-endpoint="{{ route('riset-match.cari', [], false) }}"
     data-profile-base="{{ route('maestro.index', [], false) }}"
     data-i18n="{{ json_encode($messages, JSON_UNESCAPED_UNICODE) }}">
    <div class="card-body p-4">
        @if ($heading)
            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <h2 class="h5 mb-1">Riset Match</h2>
                    <p class="small text-body-secondary mb-0">{{ __('Temukan dosen yang cocok diajak berkolaborasi dari topik karya mereka.') }}</p>
                </div>
            </div>
        @endif

        <div class="rm-grid">
            <div class="rm-controls">
                <div>
                    <div class="rm-label">{{ __('Topik SDG') }} <em id="rm-count">{{ __(':count dipilih', ['count' => 0]) }}</em></div>
                    <div class="rm-chips" id="rm-topics"><span class="small text-body-secondary">{{ __('Memuat SDG...') }}</span></div>
                    <p class="rm-hint mb-0">{{ __('Dosen dicocokkan dari tanda SDG pada karyanya dan matching words SDG di judul karya. SDG yang pudar belum punya karya.') }}</p>
                </div>
                <div>
                    <label class="rm-label" for="rm-q">{{ __('Kata kunci tambahan') }} <em>{{ __('opsional') }}</em></label>
                    <input type="text" id="rm-q" class="form-control form-control-sm" placeholder="{{ __('contoh: umkm, kecerdasan buatan') }}" autocomplete="off" aria-describedby="rm-q-hint">
                    <p class="rm-hint mb-0" id="rm-q-hint">{{ __('Pisahkan dengan koma. Dicari di judul dan keywords karya dosen.') }}</p>
                    <div id="rm-suggest" hidden>
                        <div class="rm-hint mb-1">{{ __('Keywords yang sering dipakai:') }}</div>
                        <div class="rm-chips" id="rm-suggest-list"></div>
                    </div>
                </div>
                <div class="row g-2">
                    <div class="col-12">
                        <label class="rm-label" for="rm-kind">{{ __('Jenis karya') }}</label>
                        <select id="rm-kind" class="form-select form-select-sm">
                            <option value="">{{ __('Semua jenis') }}</option>
                            <option value="RESEARCH">{{ \App\Enums\WorkType::Research->label() }}</option>
                            <option value="PKM">{{ \App\Enums\WorkType::Pkm->label() }}</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="rm-label" for="rm-prodi">{{ __('Program studi') }}</label>
                        <select id="rm-prodi" class="form-select form-select-sm"><option value="">{{ __('Semua program studi') }}</option></select>
                    </div>
                </div>
                <button type="button" class="btn btn-link btn-sm p-0 text-body-secondary align-self-start" id="rm-reset">{{ __('Atur ulang') }}</button>
            </div>

            <div class="rm-results">
                <div class="d-flex justify-content-between align-items-baseline">
                    <h3 class="h6 fw-bold mb-0" id="rm-title">{{ __('Rekomendasi') }}</h3>
                    <span class="small text-body-secondary" id="rm-note"></span>
                </div>
                <p class="rm-hint mb-0" id="rm-explain" hidden>{{ __('Persentase menggabungkan banyaknya karya yang cocok (75%, penuh pada 3 karya per pilihan) dan porsi karya dosen yang cocok (25%).') }}</p>
                <div id="rm-list" class="rm-list" aria-live="polite"></div>
                <button type="button" class="btn btn-link btn-sm align-self-center" id="rm-more" hidden></button>
            </div>
        </div>
    </div>
</div>
