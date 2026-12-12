<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\PageViewSubject;
use App\Enums\WorkSource;
use App\Enums\WorkStatus;
use App\Enums\WorkType;
use App\Models\LecturerProfile;
use App\Models\PageView;
use App\Models\StudyProgram;
use App\Models\Work;
use App\Repositories\Concerns\EscapesLike;
use App\Support\TitleKey;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya pintu akses database untuk karya (Work) dan relasinya.
 * Controller dan service memanggil kelas ini, tidak pernah Work::where(...) langsung.
 */
class WorkRepository
{
    use EscapesLike;

    public const PAGE_SIZE = 12;

    /** Urutan daftar katalog yang diterima findPublished(); selain ini jatuh ke 'latest'. */
    public const SORTS = ['latest', 'oldest', 'downloads', 'title_asc', 'title_desc', 'year_desc', 'year_asc'];

    /** Relasi yang dibutuhkan kartu karya di daftar publik. */
    private const LIST_RELATIONS = ['faculty', 'authors.lecturerProfile', 'sdgs', 'studyProgram', 'roadmapTopic.stream'];

    /** Relasi lengkap untuk halaman detail. */
    private const DETAIL_RELATIONS = [
        'faculty', 'studyProgram', 'authors.lecturerProfile', 'sdgs', 'keywords', 'themes', 'pkmFocusAreas',
        'roadmapTopic.stream', 'roadmapTopic.roadmapYear', 'sourceWork', 'pkmFollowUps',
    ];

    // ---- Publik (hanya PUBLISHED) ------------------------------------------------

    /**
     * Daftar publik terpaginasi.
     *
     * @param  array{query?:?string, faculty_id?:?int, study_program_id?:?int, year?:?int, type?:?string, sdg?:?int, roadmap_topic_id?:?int, sort?:?string}  $filter
     */
    public function findPublished(array $filter = [], int $perPage = self::PAGE_SIZE): LengthAwarePaginator
    {
        $query = Work::query()->catalog()->with(self::LIST_RELATIONS);

        $this->applyFilters($query, $filter);

        match ($filter['sort'] ?? 'latest') {
            'downloads' => $query->orderByDesc('works.download_count'),
            'oldest' => $query->orderBy('works.published_at'),
            'title_asc' => $query->orderBy('works.title'),
            'title_desc' => $query->orderByDesc('works.title'),
            'year_desc' => $query->orderByDesc('works.year')->orderBy('works.title'),
            'year_asc' => $query->orderBy('works.year')->orderBy('works.title'),
            default => $query->orderByDesc('works.published_at'),
        };

        return $query->orderByDesc('works.id')->paginate($perPage);
    }

    public function latestPublished(int $limit, ?WorkType $type = null): Collection
    {
        return Work::query()->catalog()->with(self::LIST_RELATIONS)
            ->when($type !== null, fn (Builder $q) => $q->where('works.type', $type->value))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->limit($limit)->get();
    }

    /**
     * Karya terbit yang paling sering dikunjungi sejak $since (null = sepanjang waktu), opsional per jenis.
     * Setiap model membawa atribut total_views. Karya tanpa kunjungan pada periode itu tidak ikut.
     */
    public function mostViewed(?WorkType $type, ?CarbonInterface $since, int $limit): Collection
    {
        return Work::query()->catalog()
            ->joinSub(PageView::totals(PageViewSubject::Work, $since), 'pv', 'pv.subject_id', '=', 'works.id')
            ->select('works.*', 'pv.total_views')
            ->with(self::LIST_RELATIONS)
            ->when($type !== null, fn (Builder $q) => $q->where('works.type', $type->value))
            ->orderByDesc('pv.total_views')->orderByDesc('works.published_at')->orderByDesc('works.id')
            ->limit($limit)->get();
    }

    /**
     * Klasifikasi karya terbit per fakultas: jumlah karya (sepanjang waktu) dan kunjungan sejak $since.
     * Diurutkan menurut kunjungan, lalu jumlah karya, lalu nama.
     *
     * @return \Illuminate\Support\Collection<int, object{id:int, name:string, works:int, views:int}>
     */
    public function classificationByFaculty(?WorkType $type, ?CarbonInterface $since): \Illuminate\Support\Collection
    {
        return Work::query()->catalog()
            ->join('study_programs', 'study_programs.id', '=', 'works.study_program_id')
            ->join('faculties', 'faculties.id', '=', 'study_programs.faculty_id')
            ->leftJoinSub(PageView::totals(PageViewSubject::Work, $since), 'pv', 'pv.subject_id', '=', 'works.id')
            ->when($type !== null, fn (Builder $q) => $q->where('works.type', $type->value))
            ->selectRaw('faculties.id AS id, faculties.name AS name, COUNT(works.id) AS works, COALESCE(SUM(pv.total_views), 0) AS views')
            ->groupBy('faculties.id', 'faculties.name')
            ->orderByRaw('COALESCE(SUM(pv.total_views), 0) DESC')->orderByRaw('COUNT(works.id) DESC')->orderBy('faculties.name')
            ->toBase()->get()
            ->map(fn ($row): object => (object) [
                'id' => (int) $row->id, 'name' => (string) $row->name, 'works' => (int) $row->works, 'views' => (int) $row->views,
            ]);
    }

    public function mostDownloaded(int $limit): Collection
    {
        return Work::query()->catalog()->with(self::LIST_RELATIONS)
            ->orderByDesc('download_count')->orderByDesc('published_at')
            ->limit($limit)->get();
    }

    /** null bila tidak ada atau belum terbit, supaya halaman memanggil abort(404) (FR-PUB-06). */
    public function findPublishedById(int $id): ?Work
    {
        return Work::query()->catalog()->with(self::DETAIL_RELATIONS)->find($id);
    }

    /**
     * Jumlah karya terbit per jenis, mis. ['RESEARCH' => 10, 'PKM' => 4].
     *
     * @return array<string, int>
     */
    public function countPublishedByType(): array
    {
        return Work::query()->catalog()->select('type', DB::raw('COUNT(*) AS total'))
            ->groupBy('type')->get()
            ->mapWithKeys(fn ($row): array => [$row->type->value => (int) $row->total])->all();
    }

    /**
     * Jumlah semua karya terbit per jenis, termasuk HKI dan buku (yang tidak masuk katalog). Dipakai untuk
     * keterangan "tercatat dari SINTA" di beranda, bukan untuk daftar katalog.
     *
     * @return array<string, int>
     */
    public function countAllPublishedByType(): array
    {
        return Work::query()->published()->select('type', DB::raw('COUNT(*) AS total'))
            ->groupBy('type')->pluck('total', 'type')->map(fn ($total): int => (int) $total)->all();
    }

    public function countPublished(): int
    {
        return Work::query()->catalog()->count();
    }

    /**
     * Ringkasan seluruh isi katalog untuk halaman LENTERA: total, jumlah per jenis, rentang tahun,
     * jumlah per fakultas, dan karya yang belum punya prodi (petunjuk kelengkapan data).
     *
     * @return array{total:int, by_type:array<string,int>, first_year:?int, last_year:?int, without_program:int, faculties:\Illuminate\Support\Collection<int, object{id:int, name:string, works:int}>}
     */
    public function catalogOverview(): array
    {
        $byType = $this->countPublishedByType();

        $years = Work::query()->catalog()
            ->selectRaw('MIN(works.year) AS first_year, MAX(works.year) AS last_year')
            ->toBase()->first();

        $faculties = Work::query()->catalog()
            ->join('study_programs', 'study_programs.id', '=', 'works.study_program_id')
            ->join('faculties', 'faculties.id', '=', 'study_programs.faculty_id')
            ->selectRaw('faculties.id AS id, faculties.name AS name, COUNT(works.id) AS works')
            ->groupBy('faculties.id', 'faculties.name')
            ->orderBy('faculties.name')
            ->toBase()->get()
            ->map(fn ($row): object => (object) ['id' => (int) $row->id, 'name' => (string) $row->name, 'works' => (int) $row->works]);

        return [
            'total' => array_sum($byType),
            'by_type' => $byType,
            'first_year' => $years?->first_year === null ? null : (int) $years->first_year,
            'last_year' => $years?->last_year === null ? null : (int) $years->last_year,
            'without_program' => Work::query()->catalog()->whereNull('works.study_program_id')->count(),
            'faculties' => $faculties,
        ];
    }

    public function countBooksAndHki(): int
    {
        return Work::query()->whereIn('type', [WorkType::Buku->value, WorkType::Hki->value])->count();
    }

    /** Kandidat "karya serupa": terbit, bukan karya itu sendiri, berbagi topik/SDG/prodi/kata kunci. */
    public function findSimilarCandidates(Work $work, int $limit = 50): Collection
    {
        $sdgNumbers = $work->sdgs->pluck('number')->all();
        $keywords = $work->keywords->pluck('keyword')->all();

        return Work::query()->catalog()
            ->with(['faculty', 'studyProgram', 'authors', 'sdgs', 'keywords', 'roadmapTopic.stream'])
            ->whereKeyNot($work->getKey())
            ->where(function (Builder $q) use ($work, $sdgNumbers, $keywords): void {
                $q->whereRaw('1 = 0');
                if ($work->roadmap_topic_id !== null) {
                    $q->orWhere('roadmap_topic_id', $work->roadmap_topic_id);
                }
                if ($sdgNumbers !== []) {
                    $q->orWhereHas('sdgs', fn (Builder $s) => $s->whereIn('sdgs.number', $sdgNumbers));
                }
                $q->orWhere('study_program_id', $work->study_program_id);
                if ($keywords !== []) {
                    $q->orWhereHas('keywords', fn (Builder $k) => $k->whereIn('keyword', $keywords));
                }
            })
            ->orderByDesc('published_at')
            ->limit($limit)->get();
    }

    /**
     * Tahun karya yang sudah terbit, terbaru dulu. Untuk dropdown filter tahun.
     *
     * @return array<int, int>
     */
    public function getPublishedYears(): array
    {
        return Work::query()->catalog()->distinct()->orderByDesc('year')
            ->pluck('year')->map(fn ($year): int => (int) $year)->all();
    }

    // ---- Admin -------------------------------------------------------------------

    public function findById(int $id): ?Work
    {
        return Work::query()->with(self::DETAIL_RELATIONS)->find($id);
    }

    /**
     * Daftar semua karya untuk admin, terbaru dulu. Filter opsional: type (RESEARCH/PKM) dan faculty_id.
     *
     * @param  array{type?:?string, faculty_id?:?int}  $filters
     */
    public function paginateForAdmin(?WorkStatus $status = null, ?string $query = null, int $perPage = 20, array $filters = []): LengthAwarePaginator
    {
        // Panel admin mengelola karya katalog (penelitian dan PkM); HKI dan buku hanya datang dari impor SINTA.
        return Work::query()->with(['faculty', 'studyProgram'])->whereIn('works.type', Work::CATALOG_TYPES)
            ->when($status !== null, fn (Builder $q) => $q->where('works.status', $status->value))
            ->when(filled($filters['type'] ?? null), fn (Builder $q) => $q->where('works.type', (string) $filters['type']))
            ->when(filled($filters['faculty_id'] ?? null), fn (Builder $q) => $this->inFaculty($q, (int) $filters['faculty_id']))
            ->when(filled($query), fn (Builder $q) => $q->whereRaw("works.title LIKE ? ESCAPE '\\'", [$this->likeContains((string) $query)]))
            ->orderByDesc('works.created_date')->orderByDesc('works.id')
            ->paginate($perPage);
    }

    /**
     * Daftar buku dan HKI untuk admin, terbaru dulu. Panel Karya hanya memuat penelitian dan PkM, jadi
     * keduanya dikelola terpisah.
     *
     * @param  array{q?:?string, kind?:?string}  $filters
     */
    public function paginateBooksAndHkiForAdmin(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        return Work::query()->with('authors')
            ->whereIn('works.type', [WorkType::Buku->value, WorkType::Hki->value])
            ->when(filled($filters['kind'] ?? null), fn (Builder $q) => $q->where('works.type', (string) $filters['kind']))
            ->when(filled($filters['q'] ?? null), fn (Builder $q) => $q->whereRaw("works.title LIKE ? ESCAPE '\\'", [$this->likeContains((string) $filters['q'])]))
            ->orderByDesc('works.created_date')->orderByDesc('works.id')
            ->paginate($perPage);
    }

    public function findBookOrHkiById(int $id): ?Work
    {
        return Work::query()->with('authors')
            ->whereIn('works.type', [WorkType::Buku->value, WorkType::Hki->value])
            ->find($id);
    }

    // ---- Pilihan untuk form admin -----------------------------------------------

    /** Karya riset yang sudah terbit, untuk pilihan "tindak lanjut riset" pada PkM. */
    public function getPublishedResearchOptions(?int $exceptId = null): Collection
    {
        return Work::query()->catalog()->where('works.type', 'RESEARCH')
            ->when($exceptId !== null, fn (Builder $q) => $q->whereKeyNot($exceptId))
            ->orderBy('works.title')->get(['works.id', 'works.title']);
    }

    /**
     * Karya dengan jenis, tahun, dan judul yang sama sudah ada. Judul dibandingkan setelah dinormalkan
     * (huruf besar/kecil dan tanda baca tidak berpengaruh), sama seperti unique index di database.
     */
    public function existsByTitle(string $type, int $year, string $title, ?int $exceptId = null): bool
    {
        // Hanya penelitian dan PkM yang dianggap kembar karena judul; HKI dan buku punya nomor sendiri (ISBN/HKI).
        if (! in_array($type, ['RESEARCH', 'PKM'], true)) {
            return false;
        }

        return Work::query()->where('type', $type)->where('year', $year)->where('title_hash', TitleKey::hash($title))
            ->when($exceptId !== null, fn (Builder $query) => $query->where('id', '<>', $exceptId))
            ->exists();
    }

    /** Karya menurut jenis, tahun, dan judul (dinormalkan); untuk mencocokkan baris impor dengan karya yang sudah ada. */
    public function findByTitle(string $type, int $year, string $title): ?Work
    {
        return Work::query()->where('type', $type)->where('year', $year)->where('title_hash', TitleKey::hash($title))->first();
    }

    public function findByExternalKey(string $key): ?Work
    {
        return Work::query()->where('external_key', $key)->first();
    }

    /** DOI sudah dipakai karya lain (tidak peka huruf besar/kecil, sama seperti unique index di SQL Server). */
    public function existsByDoi(string $doi, ?int $exceptId = null): bool
    {
        return Work::query()
            ->whereRaw('LOWER(doi) = ?', [mb_strtolower(trim($doi))])
            ->when($exceptId !== null, fn (Builder $query) => $query->where('id', '<>', $exceptId))
            ->exists();
    }

    /** Karya penelitian menurut judul persis (tidak peka huruf besar/kecil), untuk menaut PkM ke riset sumbernya. */
    public function findResearchByTitle(string $title): ?Work
    {
        return Work::query()->where('type', 'RESEARCH')->where('title_hash', TitleKey::hash($title))->first();
    }

    /** Apakah ada PkM yang menjadikan karya ini sumber risetnya (menghalangi penghapusan). */
    public function hasFollowUps(int $id): bool
    {
        return Work::query()->where('source_work_id', $id)->exists();
    }

    /** Hapus karya beserta penulis, SDG, kata kunci, dan tema (cascade dari sisi karya). */
    public function delete(Work $work): void
    {
        DB::transaction(function () use ($work): void {
            $work->delete();
            PageView::forgetSubject(PageViewSubject::Work, $work->getKey());
        });
    }

    // ---- Unduhan -----------------------------------------------------------------

    /** Tautan unduhan karya terbit; null bila tidak ada atau belum terbit (FR-PUB-06). */
    public function findDownloadInfo(int $id): ?Work
    {
        return Work::query()->catalog()->select(['id', 'download_url'])->find($id);
    }

    public function incrementDownloadCount(int $id): void
    {
        Work::query()->whereKey($id)->increment('download_count');
    }

    // ---- Tulis -------------------------------------------------------------------

    /**
     * Simpan karya beserta penulis, SDG, kata kunci, tema/bidang fokus dalam
     * satu transaksi. Karya langsung terbit (status PUBLISHED).
     *
     * @param  array<string, mixed>  $data  kolom articles + keywords[], sdg_numbers[],
     *                                      theme_ids[], pkm_focus_area_ids[], authors[] (['author_id' => int, 'corresponding' => bool]) berurut
     */
    public function create(array $data): Work
    {
        return DB::transaction(function () use ($data): Work {
            // Karya yang disimpan admin langsung terbit, apa pun isi $data.
            $work = new Work(array_merge(
                Arr::only($data, (new Work)->getFillable()),
                ['status' => WorkStatus::Published->value, 'published_at' => now()],
            ));
            if (isset($data['created_by'])) {
                $work->created_by = $work->updated_by = (int) $data['created_by'];
            }
            $work->save();

            $this->syncRelations($work, $data);

            return $work->load(self::LIST_RELATIONS);
        });
    }

    /** Ubah kolom karya dan ganti isi relasinya; status dan waktu terbit tidak berubah. */
    public function update(Work $work, array $data): Work
    {
        return DB::transaction(function () use ($work, $data): Work {
            $work->update(Arr::only($data, array_diff((new Work)->getFillable(), ['status', 'published_at', 'source', 'external_key'])));
            $this->syncRelations($work, $data);

            return $work->refresh()->load(self::LIST_RELATIONS);
        });
    }

    // ---- Per penulis/dosen (profil MAESTRO) --------------------------------------

    /** Tahun pada grafik batang di profil: enam tahun terakhir. @return array<int, int> */
    public static function statYears(): array
    {
        $current = (int) date('Y');

        return range($current - 5, $current);
    }

    /**
     * Semua karya terbit satu penulis (penelitian, PkM, HKI, dan buku), terbaru dulu, untuk daftar karya di
     * profil dosen. HKI dan buku tampil tanpa tautan karena tidak punya halaman rincian (WorkType::hasDetailPage).
     */
    public function findByAuthor(int $authorId): Collection
    {
        return Work::query()->published()
            ->with(['faculty', 'authors.lecturerProfile', 'sdgs', 'studyProgram', 'roadmapTopic.stream'])
            ->whereHas('authors', fn (Builder $q) => $q->where('authors.id', $authorId))
            ->orderByDesc('year')->orderBy('type')->orderBy('title')
            ->get();
    }

    /**
     * Jumlah karya terbit per jenis (termasuk HKI dan buku) dan per tahun untuk satu penulis, serta total kali dibuka.
     * "opened" hanya berarti untuk karya katalog.
     *
     * @return array{counts: array<string, int>, perYear: array<string, array<int, int>>, total: int, opened: int}
     */
    public function statsByAuthor(int $authorId): array
    {
        $types = array_map(fn (WorkType $type): string => $type->value, WorkType::cases());
        $counts = array_fill_keys($types, 0);
        $perYear = array_fill_keys($types, array_fill_keys(self::statYears(), 0));

        $rows = DB::table('works')
            ->join('work_authors', 'work_authors.work_id', '=', 'works.id')
            ->where('work_authors.author_id', $authorId)
            ->where('works.status', WorkStatus::Published->value)
            ->selectRaw('works.type AS type, works.year AS year, COUNT(*) AS total, COALESCE(SUM(works.download_count), 0) AS opened')
            ->groupBy('works.type', 'works.year')
            ->get();

        $opened = 0;
        foreach ($rows as $row) {
            $counts[$row->type] += (int) $row->total;
            $opened += (int) $row->opened;
            if (isset($perYear[$row->type][(int) $row->year])) {
                $perYear[$row->type][(int) $row->year] = (int) $row->total;
            }
        }

        return ['counts' => $counts, 'perYear' => $perYear, 'total' => array_sum($counts), 'opened' => $opened];
    }

    /**
     * Dosen publik yang paling sering berkarya bersama dosen ini.
     *
     * @return \Illuminate\Support\Collection<int, object{id: int, slug: string, name: string, weight: int}>
     */
    public function topCollaborators(int $authorId, int $limit = 12): \Illuminate\Support\Collection
    {
        // Kolaborasi dihitung dari karya katalog saja (penelitian dan PkM), bukan dari HKI dan buku.
        return DB::table('work_authors as me')
            ->join('works as w', 'w.id', '=', 'me.work_id')
            ->whereIn('w.type', Work::CATALOG_TYPES)->where('w.status', WorkStatus::Published->value)
            ->join('work_authors as other', function ($join): void {
                $join->on('other.work_id', '=', 'me.work_id')->on('other.author_id', '<>', 'me.author_id');
            })
            ->join('authors as a', 'a.id', '=', 'other.author_id')
            ->join('lecturer_profiles as lp', 'lp.author_id', '=', 'a.id')
            ->where('me.author_id', $authorId)
            ->where('lp.is_public', true)
            ->selectRaw('a.id AS id, lp.slug AS slug, a.name AS name, COUNT(*) AS weight')
            ->groupBy('a.id', 'lp.slug', 'a.name')
            ->orderByDesc('weight')->orderBy('a.name')
            ->limit($limit)
            ->get();
    }

    /**
     * Jaringan kolaborasi: dosen ini, rekan tersering, dan garis di antara semuanya.
     * Bobot garis adalah jumlah karya bersama.
     *
     * @return array{nodes: array<int, array{id: int, slug: string, name: string, isCenter: bool}>, edges: array<int, array{source: int, target: int, weight: int}>}
     */
    public function networkFor(LecturerProfile $center, int $maxNeighbors = 18): array
    {
        $neighbors = $this->topCollaborators($center->id, $maxNeighbors);
        $ids = $neighbors->pluck('id')->map(fn ($id): int => (int) $id)->push($center->id)->all();

        $nodes = [['id' => $center->id, 'slug' => (string) $center->slug, 'name' => $center->name, 'isCenter' => true]];
        foreach ($neighbors as $neighbor) {
            $nodes[] = ['id' => (int) $neighbor->id, 'slug' => (string) $neighbor->slug, 'name' => (string) $neighbor->name, 'isCenter' => false];
        }

        $edges = DB::table('work_authors as a')
            ->join('works as w', 'w.id', '=', 'a.work_id')
            ->whereIn('w.type', Work::CATALOG_TYPES)->where('w.status', WorkStatus::Published->value)
            ->join('work_authors as b', function ($join): void {
                $join->on('b.work_id', '=', 'a.work_id')->on('b.author_id', '>', 'a.author_id');
            })
            ->whereIn('a.author_id', $ids)
            ->whereIn('b.author_id', $ids)
            ->selectRaw('a.author_id AS source, b.author_id AS target, COUNT(*) AS weight')
            ->groupBy('a.author_id', 'b.author_id')
            ->get()
            ->map(fn ($edge): array => ['source' => (int) $edge->source, 'target' => (int) $edge->target, 'weight' => (int) $edge->weight])
            ->all();

        return ['nodes' => $nodes, 'edges' => $edges];
    }

    /**
     * Simpan satu karya dari ekspor SINTA.
     *
     * - $workId null: karya baru (sumber SINTA, langsung terbit), dosen menjadi penulis berurutan.
     * - $workId terisi dan karya itu berasal dari SINTA: kolom SINTA diperbarui dan daftar dosen diganti.
     * - $workId terisi dan karya itu input admin/Excel: hanya kunci dan keterangan SINTA yang dilekatkan,
     *   dosen yang belum tercatat ditambahkan di akhir; penulis lain (mahasiswa, eksternal) tidak disentuh.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, int>  $authorIds  id penulis (dosen) berurut
     */
    public function saveFromSinta(?int $workId, array $attributes, array $authorIds): Work
    {
        return DB::transaction(function () use ($workId, $attributes, $authorIds): Work {
            if ($workId === null) {
                $work = Work::create(Arr::only($attributes, (new Work)->getFillable()) + [
                    'status' => WorkStatus::Published->value, 'published_at' => now(), 'source' => 'SINTA',
                ]);
                $this->attachAuthors($work, $authorIds, 1);

                return $work;
            }

            $work = Work::query()->findOrFail($workId);
            $fromSinta = $work->source === WorkSource::Sinta;
            $columns = $fromSinta
                ? ['external_key', 'title', 'year', 'detail', 'authors_text', 'roadmap_note', 'relevance_score', 'relevance_category']
                : ['external_key', 'detail', 'authors_text', 'roadmap_note', 'relevance_score', 'relevance_category'];
            $values = Arr::only($attributes, $columns);
            if (! $fromSinta) {
                // Karya input admin/Excel: nilai kosong dari SINTA tidak boleh menimpa isi yang sudah ada.
                $values = array_filter($values, fn ($value): bool => $value !== null);
            }
            $work->update($values);

            if ($authorIds === []) {
                // Tidak ada dosen yang dikenal pada baris ini: jangan menghapus penulis yang sudah tercatat.
            } elseif ($fromSinta) {
                // Urutan lama digeser dulu supaya unique (work_id, position) tidak bentrok saat sync.
                $position = DB::getQueryGrammar()->wrap('position');
                DB::table('work_authors')->where('work_id', $work->id)->update(['position' => DB::raw("{$position} + 1000")]);
                $rows = [];
                foreach (array_values($authorIds) as $index => $authorId) {
                    $rows[$authorId] = ['position' => $index + 1, 'corresponding' => false];
                }
                $this->syncWithAudit($work->authors(), $rows);
            } else {
                $current = DB::table('work_authors')->where('work_id', $work->id)->pluck('author_id')->map(fn ($id): int => (int) $id)->all();
                $next = (int) DB::table('work_authors')->where('work_id', $work->id)->max('position') + 1;
                $this->attachAuthors($work, array_values(array_diff($authorIds, $current)), $next);
            }

            return $work;
        });
    }

    /** @param  array<int, int>  $authorIds */
    private function attachAuthors(Work $work, array $authorIds, int $startPosition): void
    {
        $rows = [];
        foreach (array_values($authorIds) as $index => $authorId) {
            $rows[$authorId] = ['position' => $startPosition + $index, 'corresponding' => false];
        }
        if ($rows !== []) {
            $this->syncWithAudit($work->authors(), $rows + $work->authors()->get()->mapWithKeys(fn ($author): array => [
                $author->id => ['position' => (int) $author->pivot->position, 'corresponding' => (bool) $author->pivot->corresponding],
            ])->all());
        }
    }

    /** @return array<int, string> */
    public function getExternalKeys(): array
    {
        return Work::query()->whereNotNull('external_key')->pluck('external_key')->all();
    }

    // ---- Internal ----------------------------------------------------------------

    /** @param  array<string, mixed>  $data */
    private function syncRelations(Work $work, array $data): void
    {
        if (isset($data['sdg_numbers'])) {
            $this->syncWithAudit($work->sdgs(), array_fill_keys($data['sdg_numbers'], []));
        }
        if (isset($data['theme_ids'])) {
            $this->syncWithAudit($work->themes(), array_fill_keys($data['theme_ids'], []));
        }
        if (isset($data['pkm_focus_area_ids'])) {
            $this->syncWithAudit($work->pkmFocusAreas(), array_fill_keys($data['pkm_focus_area_ids'], []));
        }

        if (isset($data['authors'])) {
            // Posisi lama digeser dulu supaya urutan baru (mis. dua penulis bertukar tempat) tidak
            // menabrak unique (work_id, position) di tengah sync. Maksimal 30 penulis per karya.
            $position = DB::getQueryGrammar()->wrap('position');
            DB::table('work_authors')->where('work_id', $work->id)->update(['position' => DB::raw("{$position} + 1000")]);

            $rows = [];
            foreach (array_values($data['authors']) as $index => $author) {
                $rows[$author['author_id']] = [
                    'position' => $index + 1,
                    'corresponding' => (bool) ($author['corresponding'] ?? false),
                ];
            }
            $this->syncWithAudit($work->authors(), $rows);
        }

        if (isset($data['keywords'])) {
            $work->keywords()->delete();
            // Tidak peka huruf besar/kecil, selaras dengan unique (work_id, keyword) di SQL Server.
            $unique = [];
            foreach ($data['keywords'] as $keyword) {
                $keyword = trim((string) $keyword);
                if ($keyword !== '') {
                    $unique[mb_strtolower($keyword)] ??= $keyword;
                }
            }
            $work->keywords()->createMany(array_map(fn (string $k): array => ['keyword' => $k], array_values($unique)));
        }
    }

    /**
     * Pivot belum punya model sendiri, jadi kolom audit diisi lewat atribut pivot. Baris yang sudah
     * ada mempertahankan pencatat awalnya; hanya updated_by dan updated_date yang berubah.
     *
     * @param  array<int, array<string, mixed>>  $rows  id terkait => atribut pivot
     */
    private function syncWithAudit(BelongsToMany $relation, array $rows): void
    {
        $existing = $relation->allRelatedIds()->flip();
        $userId = Auth::id();

        $relation->sync(collect($rows)->map(fn (array $attributes, int $id): array => $attributes + ($existing->has($id)
            ? ['updated_by' => $userId, 'updated_date' => now()]
            : ['created_by' => $userId, 'updated_by' => $userId]
        ))->all());
    }

    private function inFaculty(Builder $query, int $facultyId): void
    {
        $query->whereIn('works.study_program_id', StudyProgram::query()->select('id')->where('faculty_id', $facultyId));
    }

    /** @param  array<string, mixed>  $filter */
    private function applyFilters(Builder $query, array $filter): void
    {
        if (filled($filter['query'] ?? null)) {
            $like = $this->likeContains((string) $filter['query']);
            $query->where(function (Builder $q) use ($like): void {
                $q->whereRaw("works.title LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereHas('authors', fn (Builder $a) => $a->whereRaw("authors.name LIKE ? ESCAPE '\\'", [$like]))
                    ->orWhereHas('keywords', fn (Builder $k) => $k->whereRaw("work_keywords.keyword LIKE ? ESCAPE '\\'", [$like]));
            });
        }

        if (filled($filter['faculty_id'] ?? null)) {
            $this->inFaculty($query, (int) $filter['faculty_id']);
        }
        if (filled($filter['year'] ?? null)) {
            $query->where('works.year', (int) $filter['year']);
        }
        if (filled($filter['type'] ?? null)) {
            $type = WorkType::tryFrom((string) $filter['type']);
            if ($type !== null) {
                $query->where('works.type', $type->value);
            }
        }
        if (filled($filter['roadmap_topic_id'] ?? null)) {
            $query->where('works.roadmap_topic_id', (int) $filter['roadmap_topic_id']);
        }
        if (filled($filter['study_program_id'] ?? null)) {
            $query->where('works.study_program_id', (int) $filter['study_program_id']);
        }
        if (filled($filter['sdg'] ?? null)) {
            $query->whereHas('sdgs', fn (Builder $s) => $s->where('sdgs.number', (int) $filter['sdg']));
        }
    }
}
