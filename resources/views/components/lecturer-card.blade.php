@props(['lecturer', 'compact' => false])
<a href="{{ route('maestro.show', $lecturer->slug) }}" class="card h-100 article-card lecturer-card text-decoration-none text-body @if ($compact) lc-compact @endif">
    <div class="card-body">
        <div class="d-flex align-items-start gap-3">
            <x-lecturer-avatar :lecturer="$lecturer" />
            <div class="flex-grow-1 min-w-0">
                <div class="fw-semibold lc-name">{{ $lecturer->full_name }}</div>
                <div class="small text-body-secondary">
                    {{ collect([$lecturer->academic_rank, $lecturer->studyProgram?->name])->filter()->implode(' · ') ?: __('Data jabatan dan prodi belum tersedia') }}
                </div>
            </div>
            <span class="lc-h" title="{{ __('H-index Scopus') }}"><b>{{ $lecturer->scopus_h_index }}</b><small>H-index</small></span>
        </div>
        @unless ($compact)
            <div class="lc-metrics">
                <span title="{{ __('Dokumen Scopus') }}"><i class="bi bi-journal-check" aria-hidden="true"></i>{{ \App\Support\LocalNumber::choice(':count dokumen', $lecturer->scopus_docs) }}</span>
                <span title="{{ __('Sitasi Scopus') }}"><i class="bi bi-quote" aria-hidden="true"></i>{{ \App\Support\LocalNumber::choice(':count sitasi', $lecturer->scopus_citations) }}</span>
                <span title="{{ __('Penelitian dan PkM') }}"><i class="bi bi-journal-text" aria-hidden="true"></i>{{ \App\Support\LocalNumber::choice(':count karya', $lecturer->works_count) }}</span>
            </div>
        @endunless
    </div>
</a>
