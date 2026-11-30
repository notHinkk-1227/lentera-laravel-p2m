@props(['lecturer'])

<div class="card mt-3 rm-card" id="riset-match"
     data-endpoint="{{ route('maestro.match', $lecturer->slug) }}"
     data-profile-base="{{ url('/maestro') }}">
    <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
            <div>
                <h2 class="h5 mb-1">Riset Match</h2>
                <p class="small text-body-secondary mb-0">Temukan dosen yang cocok diajak berkolaborasi dari topik karya mereka.</p>
            </div>
        </div>

        <div class="rm-grid">
            <div class="rm-controls">
                <div>
                    <div class="rm-label">Topik riset <em id="rm-count">0 dipilih</em></div>
                    <div class="rm-chips" id="rm-topics"><span class="small text-body-secondary">Memuat topik...</span></div>
                </div>
                <div>
                    <label class="rm-label" for="rm-q">Kata kunci tambahan <em>opsional</em></label>
                    <input type="text" id="rm-q" class="form-control form-control-sm" placeholder="contoh: lereng, beton, anggaran" autocomplete="off">
                </div>
                <div class="row g-2">
                    <div class="col-12">
                        <label class="rm-label" for="rm-kind">Jenis karya</label>
                        <select id="rm-kind" class="form-select form-select-sm">
                            <option value="">Semua jenis</option>
                            <option value="RESEARCH">Penelitian</option>
                            <option value="PKM">PkM</option>
                            <option value="HKI">HKI</option>
                            <option value="BUKU">Buku</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="rm-label" for="rm-prodi">Program studi</label>
                        <select id="rm-prodi" class="form-select form-select-sm"><option value="">Semua program studi</option></select>
                    </div>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="rm-new">
                    <label class="form-check-label small" for="rm-new">Sembunyikan yang sudah pernah berkolaborasi</label>
                </div>
                <button type="button" class="btn btn-link btn-sm p-0 text-body-secondary align-self-start" id="rm-reset">Atur ulang</button>
            </div>

            <div class="rm-results">
                <div class="d-flex justify-content-between align-items-baseline">
                    <h3 class="h6 fw-bold mb-0" id="rm-title">Rekomendasi</h3>
                    <span class="small text-body-secondary" id="rm-note"></span>
                </div>
                <div id="rm-list" class="rm-list" aria-live="polite"></div>
                <button type="button" class="btn btn-link btn-sm align-self-center" id="rm-more" hidden></button>
            </div>
        </div>
    </div>
</div>
