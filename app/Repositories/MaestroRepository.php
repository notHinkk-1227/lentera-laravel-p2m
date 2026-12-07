<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\PageViewSubject;
use App\Models\AuthorAlias;
use App\Models\LecturerProfile;
use App\Models\PageView;
use App\Models\PublicationStat;
use App\Repositories\Concerns\EscapesLike;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Direktori MAESTRO. Profil publik = LecturerProfile dengan is_public = 1.
 * Daftar karya, jumlah karya, dan kecocokan memakai karya katalog (penelitian dan PkM); HKI dan buku hanya jumlahnya per dosen. NIDN tidak pernah ikut diambil ke tampilan karena
 * model menyembunyikannya. Karya dosen datang dari satu tabel (works) lewat work_authors.
 */
class MaestroRepository
{
    use EscapesLike;

    public const PAGE_SIZE = 24;

    public function paginatePublic(?string $query = null, ?int $facultyId = null, int $perPage = self::PAGE_SIZE, ?int $programId = null, string $sort = 'name'): LengthAwarePaginator
    {
        $builder = $this->publicProfiles()
            ->with(['author', 'faculty', 'studyProgram'])
            ->withCount(['works' => fn (Builder $q) => $q->catalog()])
            ->when(filled($query), fn (Builder $q) => $this->matchingName($q, (string) $query))
            ->when($facultyId !== null, fn (Builder $q) => $q->whereHas('studyProgram', fn (Builder $p) => $p->where('faculty_id', $facultyId)))
            ->when($programId !== null, fn (Builder $q) => $q->where('lecturer_profiles.study_program_id', $programId));

        match ($sort) {
            'hindex' => $builder->orderByDesc('lecturer_profiles.scopus_h_index')->orderByDesc('lecturer_profiles.scopus_citations'),
            'citations' => $builder->orderByDesc('lecturer_profiles.scopus_citations'),
            'score' => $builder->orderByDesc('lecturer_profiles.sinta_score_overall'),
            'works' => $builder->orderByDesc('works_count'),
            default => null,
        };

        return $builder->orderBy('authors.name')->orderBy('lecturer_profiles.author_id')->paginate($perPage);
    }

    /**
     * Dosen publik teratas untuk beranda.
     *
     * $sort: 'hindex' (h-index Scopus), 'citations' (sitasi Scopus), atau 'views' (kunjungan profil sejak
     * $since, null = sepanjang waktu). Untuk 'hindex' dan 'citations' dosen tanpa data (0/null) tidak ikut;
     * untuk 'views' dosen tanpa kunjungan pada periode itu tidak ikut. Model 'views' membawa total_views.
     */
    public function top(string $sort, int $limit = 5, ?CarbonInterface $since = null): Collection
    {
        $builder = $this->publicProfiles()->select('lecturer_profiles.*');

        match ($sort) {
            'views' => $builder
                ->joinSub(PageView::totals(PageViewSubject::Author, $since), 'pv', 'pv.subject_id', '=', 'lecturer_profiles.author_id')
                ->addSelect('pv.total_views')
                ->orderByDesc('pv.total_views'),
            'citations' => $builder->where('lecturer_profiles.scopus_citations', '>', 0)->orderByDesc('lecturer_profiles.scopus_citations'),
            default => $builder->where('lecturer_profiles.scopus_h_index', '>', 0)
                ->orderByDesc('lecturer_profiles.scopus_h_index')->orderByDesc('lecturer_profiles.scopus_citations'),
        };

        return $builder->with(['author', 'faculty', 'studyProgram'])->withCount(['works' => fn (Builder $q) => $q->catalog()])
            ->orderBy('authors.name')->orderBy('lecturer_profiles.author_id')
            ->limit($limit)->get();
    }

    /** null bila slug tidak ada atau profilnya tidak publik, supaya halaman memanggil abort(404). */
    public function findPublicBySlug(string $slug): ?LecturerProfile
    {
        return $this->publicProfiles()->with(['author', 'faculty', 'studyProgram'])->where('lecturer_profiles.slug', $slug)->first();
    }

    public function countPublic(): int
    {
        return $this->publicProfiles()->count();
    }

    /**
     * Dosen publik yang namanya (atau salah satu aliasnya) cocok, untuk halaman pencarian.
     *
     * @return array{items: Collection, total: int}
     */
    public function searchPublic(string $query, int $limit = 4): array
    {
        $matching = fn (): Builder => $this->matchingName($this->publicProfiles(), $query);

        return [
            'items' => $matching()->with(['author', 'studyProgram'])->orderBy('authors.name')->limit($limit)->get(),
            'total' => $matching()->count(),
        ];
    }

    /** Semua dosen publik beserta karyanya, untuk indeks Riset Match. */
    public function getPublicWithWorks(): Collection
    {
        return $this->publicProfiles()
            ->with(['author', 'studyProgram', 'works' => fn ($q) => $q->catalog()->select('works.id', 'works.type', 'works.year', 'works.title', 'works.roadmap_note')])
            ->get();
    }

    /**
     * Ringkasan seluruh dosen publik untuk kartu angka di halaman MAESTRO (tidak terpengaruh filter).
     *
     * @return array{lecturers: int, scopus_docs: int, scopus_citations: int, top_h_index: int}
     */
    public function directoryOverview(): array
    {
        $row = LecturerProfile::query()
            ->where('is_public', true)
            ->selectRaw('COUNT(*) AS lecturers, COALESCE(SUM(scopus_docs), 0) AS scopus_docs, COALESCE(SUM(scopus_citations), 0) AS scopus_citations, COALESCE(MAX(scopus_h_index), 0) AS top_h_index')
            ->toBase()
            ->first();

        return [
            'lecturers' => (int) ($row->lecturers ?? 0),
            'scopus_docs' => (int) ($row->scopus_docs ?? 0),
            'scopus_citations' => (int) ($row->scopus_citations ?? 0),
            'top_h_index' => (int) ($row->top_h_index ?? 0),
        ];
    }

    /**
     * Angka publikasi universitas per tahun dan sumber (kategori ALL), untuk ditampilkan di halaman MAESTRO.
     *
     * @return array{years: array<int, int>, rows: array<string, array<int, array{documents: int, citations: int}>>, updated: ?string}
     */
    public function publicationStats(): array
    {
        $stats = PublicationStat::query()->where('category', 'ALL')->orderBy('year')->get();
        $rows = [];
        foreach ($stats as $stat) {
            $rows[$stat->source][$stat->year] = ['documents' => $stat->documents, 'citations' => $stat->citations];
        }

        return [
            'years' => $stats->pluck('year')->unique()->sortDesc()->values()->all(),
            'rows' => $rows,
            'updated' => $stats->max('exported_on')?->toDateString(),
        ];
    }

    /** Dosen publik, terhubung ke tabel authors supaya nama bisa dicari dan diurutkan. */
    private function publicProfiles(): Builder
    {
        return LecturerProfile::query()
            ->join('authors', 'authors.id', '=', 'lecturer_profiles.author_id')
            ->select('lecturer_profiles.*')
            ->where('lecturer_profiles.is_public', true);
    }

    private function matchingName(Builder $query, string $term): Builder
    {
        $like = $this->likeContains($term);

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw("authors.name LIKE ? ESCAPE '\\'", [$like])
                ->orWhereIn('lecturer_profiles.author_id', AuthorAlias::query()->select('author_id')->whereRaw("alias LIKE ? ESCAPE '\\'", [$like]));
        });
    }
}
