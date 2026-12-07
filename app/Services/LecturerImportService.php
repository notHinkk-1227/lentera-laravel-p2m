<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AuthorType;
use App\Models\Author;
use App\Models\AuthorAlias;
use App\Models\LecturerProfile;
use App\Models\StudyProgramAlias;
use App\Repositories\AuthorRepository;
use App\Repositories\StudyProgramRepository;
use App\Support\AuthorName;
use App\Support\ImportFileException;
use App\Support\SpreadsheetReader;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Impor dosen dari ekspor SINTA: identitas ke authors, data dosen ke lecturer_profiles. plan() hanya membaca dan menyusun rencana per
 * dosen; apply() menyimpan rencana itu. Dosen dicocokkan menurut sinta_id, lalu nama tanpa gelar (juga alias). Penulis bertipe DOSEN yang
 * sudah ada tanpa profil (mis. dari impor Excel) dipromosikan jadi dosen, bukan digandakan.
 * Nama yang hanya mirip tidak pernah digabung otomatis, karena bisa jadi dua orang berbeda.
 * NIDN, NUPTK, dan NRK di file ekspor sengaja tidak dibaca (NFR-PRIV-01).
 *
 * Sumber data: JSON (format lama) atau Excel ekspor SINTA yang sudah dirapikan (sheet "Export Authors" untuk
 * dosen yang tampil publik; sheet "Tidak Masuk Daftar" bila diminta, dimasukkan sebagai profil tersembunyi supaya
 * karya yang menyebut mereka tetap tersambung). Nama prodi diterjemahkan lewat tabel study_program_aliases.
 */
class LecturerImportService
{
    public const UPDATE = 'update';

    public const LINK = 'link';

    public const CREATE = 'create';

    public const REVIEW = 'review';

    public const CONFLICT = 'conflict';

    private const NEAR_MATCH_PERCENT = 90;

    public function __construct(
        private readonly AuthorRepository $authors,
        private readonly StudyProgramRepository $programs,
    ) {}

    /**
     * @param  array<string, int>  $links  sinta_id => id penulis, untuk kecocokan yang sudah diperiksa manusia
     * @return array{items: array<int, array{action: string, sinta_id: string, name: string, attributes: array<string, mixed>, author: ?Author, percent: ?int, message: ?string}>, unmapped_programs: array<string, int>}
     *
     * @throws ImportFileException bila file tidak bisa dibaca
     */
    public function plan(string $path, array $links = [], bool $includeExcluded = false): array
    {
        $rows = $this->readRows($path, $includeExcluded);

        $all = Author::query()->with('lecturerProfile')->get();
        $bySinta = $all->filter(fn (Author $a): bool => $a->lecturerProfile?->sinta_id !== null)->keyBy(fn (Author $a): string => (string) $a->lecturerProfile->sinta_id);
        // Calon untuk ditautkan: penulis DOSEN yang belum punya SINTA ID (belum punya profil, atau profil tanpa SINTA).
        $unlinked = $all->filter(fn (Author $a): bool => $a->type === AuthorType::Dosen && $a->lecturerProfile?->sinta_id === null);
        $byName = $unlinked->groupBy(fn (Author $a): string => $a->name_key);
        $aliasOwners = AuthorAlias::query()->pluck('author_id', 'alias_key')->map(fn ($id): int => (int) $id)->all();
        $slugOwners = LecturerProfile::query()->pluck('author_id', 'slug')->map(fn ($id): int => (int) $id)->all();

        // Penulis yang sudah pasti milik dosen lain di file ini bukan kandidat "mirip".
        $incomingNames = array_flip(array_map(fn (array $row): string => AuthorName::normalize($row['name']), $rows));
        $nearCandidates = $unlinked->reject(fn (Author $a): bool => isset($incomingNames[$a->name_key]));

        // Nilai dari pluck() bisa berupa teks di SQL Server; dijadikan angka supaya perbandingan ketat aman.
        $aliasMap = StudyProgramAlias::query()->pluck('study_program_id', 'alias_key')->map(fn ($id): int => (int) $id)->all();
        $programIds = $this->programs->getAll()->mapWithKeys(fn ($program): array => [StudyProgramAlias::keyOf($program->name) => $program->id])->all();

        $items = [];
        $unmapped = [];
        $claimed = [];

        foreach ($rows as $row) {
            $sintaId = filled($row['sintaId'] ?? null) ? (string) $row['sintaId'] : null;
            $slug = (string) ($row['slug'] ?? '');
            $normalized = AuthorName::normalize($row['name']);
            $sameName = $byName->get($normalized, collect());
            $aliased = isset($aliasOwners[$normalized]) ? $unlinked->firstWhere('id', $aliasOwners[$normalized]) : null;
            $action = self::CREATE;
            $author = null;
            $percent = null;
            $message = null;

            if ($sintaId !== null && $bySinta->has($sintaId)) {
                [$action, $author] = [self::UPDATE, $bySinta->get($sintaId)];
            } elseif ($sintaId !== null && isset($links[$sintaId])) {
                $author = $all->firstWhere('id', $links[$sintaId]);
                if ($author === null || $author->type !== AuthorType::Dosen || $author->lecturerProfile?->sinta_id !== null) {
                    [$action, $author, $message] = [self::CONFLICT, null, 'Penulis ID '.$links[$sintaId].' tidak ada, bukan dosen, atau sudah punya SINTA ID.'];
                } else {
                    $action = self::LINK;
                }
            } elseif ($aliased !== null) {
                [$action, $author] = [self::LINK, $aliased];
            } elseif ($sameName->count() === 1) {
                [$action, $author] = [self::LINK, $sameName->first()];
            } elseif ($sameName->count() > 1) {
                [$action, $message] = [self::CONFLICT, 'Ada '.$sameName->count().' penulis dengan nama ini: ID '.$sameName->pluck('id')->implode(', ').'.'];
            } else {
                [$candidate, $score] = $this->nearest($normalized, $nearCandidates);
                if ($candidate !== null) {
                    [$action, $author, $percent] = [self::REVIEW, $candidate, $score];
                }
            }

            $target = in_array($action, [self::UPDATE, self::LINK], true) ? $author : null;

            // Slug dari spreadsheet dibuat otomatis dari nama dan diberi akhiran angka bila sudah dipakai orang lain.
            if (($row['slugAuto'] ?? false) === true) {
                $slug = $this->uniqueSlug(Str::slug((string) $row['name']) ?: 'dosen', $slugOwners, $target?->id);
            }

            if ($target !== null && isset($claimed[$target->id])) {
                [$action, $author, $target, $message] = [self::CONFLICT, null, null, 'Penulis ID '.$target->id.' sudah dipakai dosen lain di file ini.'];
            } elseif (in_array($action, [self::UPDATE, self::LINK, self::CREATE], true)
                && isset($slugOwners[$slug]) && $slugOwners[$slug] !== $target?->id) {
                [$action, $author, $target, $message] = [self::CONFLICT, null, null, 'Slug "'.$slug.'" sudah dipakai penulis ID '.$slugOwners[$slug].'.'];
            }

            if ($target !== null) {
                $claimed[$target->id] = true;
            }
            if (in_array($action, [self::UPDATE, self::LINK, self::CREATE], true)) {
                $slugOwners[$slug] = $target->id ?? 0;
            }

            $programName = $row['studyProgram'] ?? null;
            $programKey = StudyProgramAlias::keyOf((string) $programName);
            $programId = $programName === null ? null : ($aliasMap[$programKey] ?? $programIds[$programKey] ?? null);
            if ($programId === null && $programName !== null) {
                $unmapped[$programName] = ($unmapped[$programName] ?? 0) + 1;
            }

            $items[] = [
                'action' => $action,
                'sinta_id' => (string) $sintaId,
                'name' => (string) $row['name'],
                'attributes' => $this->attributes($row, $programId, $slug),
                'author' => $author,
                'percent' => $percent,
                'message' => $message,
            ];
        }

        arsort($unmapped);

        return ['items' => $items, 'unmapped_programs' => $unmapped];
    }

    /** @param  array{items: array<int, array<string, mixed>>, unmapped_programs: array<string, int>}  $plan */
    public function apply(array $plan): void
    {
        // Statistik indeks ikut diperbarui pada setiap baris yang disimpan, jadi tandai waktunya.
        $syncedAt = ['metrics_synced_at' => now()];

        DB::transaction(function () use ($plan, $syncedAt): void {
            foreach ($plan['items'] as $item) {
                $attributes = $item['attributes'] + $syncedAt;
                match ($item['action']) {
                    self::LINK => $this->saveProfile($item['author'], $attributes),
                    // Dosen aktif tidak dipublikasikan ulang, supaya profil yang disembunyikan admin tetap tersembunyi.
                    self::UPDATE => $this->saveProfile($item['author'], $attributes['is_public']
                        ? array_diff_key($attributes, ['is_public' => true])
                        : $attributes),
                    self::CREATE => $this->saveProfile(
                        Author::create(['name' => $attributes['name'], 'type' => AuthorType::Dosen->value]),
                        $attributes,
                    ),
                    default => null,
                };
            }
        });

        Cache::forget(ResearchMatchService::CACHE_KEY);
    }

    /** Nama, tipe, dan profil dosen disimpan bersama; penulis hasil tautan otomatis dipastikan bertipe DOSEN. */
    private function saveProfile(Author $author, array $attributes): void
    {
        $author->update(['name' => $attributes['name'], 'type' => AuthorType::Dosen->value]);
        unset($attributes['name']);

        $profile = LecturerProfile::query()->find($author->id) ?? new LecturerProfile(['author_id' => $author->id]);
        $profile->fill($attributes)->save();
    }

    /**
     * @param  Collection<int, Author>  $candidates
     * @return array{0: ?Author, 1: ?int}
     */
    private function nearest(string $normalized, Collection $candidates): array
    {
        $best = null;
        $bestScore = 0.0;

        foreach ($candidates as $candidate) {
            similar_text($normalized, $candidate->name_key, $score);
            if ($score > $bestScore) {
                [$best, $bestScore] = [$candidate, $score];
            }
        }

        return $bestScore >= self::NEAR_MATCH_PERCENT ? [$best, (int) round($bestScore)] : [null, null];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function attributes(array $row, ?int $programId, string $slug): array
    {
        $attributes = [
            'sinta_id' => filled($row['sintaId'] ?? null) ? (string) $row['sintaId'] : null,
            'slug' => $slug,
            'name' => trim((string) $row['name']),
            'title_prefix' => $row['titleFront'] ?? null,
            'title_suffix' => $row['titleBack'] ?? null,
            'study_program_id' => $programId,
            'education' => $row['education'] ?? null,
            'academic_rank' => $row['academicRank'] ?? null,
            'is_public' => (bool) ($row['isActive'] ?? true),
            'sinta_score_overall' => $row['sintaScoreOverall'] ?? null,
            'sinta_score_3yr' => $row['sintaScore3Yr'] ?? null,
            'scopus_docs' => (int) ($row['scopusDocs'] ?? 0),
            'scopus_citations' => (int) ($row['scopusCitations'] ?? 0),
            'scopus_h_index' => (int) ($row['scopusHIndex'] ?? 0),
            'gs_docs' => (int) ($row['gsDocs'] ?? 0),
            'gs_citations' => (int) ($row['gsCitations'] ?? 0),
            'gs_h_index' => (int) ($row['gsHIndex'] ?? 0),
            'wos_docs' => (int) ($row['wosDocs'] ?? 0),
            'wos_citations' => (int) ($row['wosCitations'] ?? 0),
            'wos_h_index' => (int) ($row['wosHIndex'] ?? 0),
            'garuda_docs' => (int) ($row['garudaDocs'] ?? 0),
        ];

        // Ekspor Excel SINTA tidak membawa foto. Foto hanya diubah bila file (JSON lama) menyertakannya,
        // supaya foto yang diunggah admin tidak terhapus oleh impor ulang.
        if (filled($row['photoUrl'] ?? null)) {
            $attributes['photo_url'] = (string) $row['photoUrl'];
        }

        return $attributes;
    }

    /**
     * @return array<int, array<string, mixed>>
     *
     * @throws ImportFileException
     */
    private function readRows(string $path, bool $includeExcluded): array
    {
        if (! is_file($path)) {
            throw new ImportFileException("File tidak ditemukan: {$path}");
        }

        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'xlsx') {
            return $this->readSpreadsheet($path, $includeExcluded);
        }

        $rows = json_decode((string) file_get_contents($path), true);
        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new ImportFileException('Isi file harus berupa daftar dosen dalam format JSON atau file Excel (.xlsx) ekspor SINTA.');
        }

        foreach ($rows as $index => $row) {
            if (! is_array($row) || blank($row['sintaId'] ?? null) || blank($row['slug'] ?? null) || blank($row['name'] ?? null)) {
                throw new ImportFileException('Baris ke-'.($index + 1).' tidak punya sintaId, slug, atau name.');
            }
        }

        return $rows;
    }

    /**
     * Ekspor SINTA dalam Excel: baris judul di atas, header di baris yang diawali "NO".
     *
     * @return array<int, array<string, mixed>>
     */
    private function readSpreadsheet(string $path, bool $includeExcluded): array
    {
        $reader = new SpreadsheetReader;
        $rows = [];

        foreach ($reader->read($path, 'xlsx', 'Export Authors', 'NO')['rows'] as $record) {
            $row = $this->fromSheetRow($record['data'], listed: true);
            if ($row === null) {
                throw new ImportFileException('Sheet "Export Authors" baris '.$record['row'].' tidak punya nama.');
            }
            $rows[] = $row;
        }

        // Sheet ini opsional. Diperiksa dulu karena pembaca memakai satu-satunya sheet bila namanya tidak ditemukan,
        // yang akan membaca daftar resmi dua kali dan menyembunyikan profil mereka.
        $hasExcludedSheet = in_array('tidak masuk daftar', array_map('mb_strtolower', array_map('trim', $reader->sheetNames($path))), true);
        if ($includeExcluded && $hasExcludedSheet) {
            foreach ($reader->read($path, 'xlsx', 'Tidak Masuk Daftar', 'NO')['rows'] as $record) {
                $row = $this->fromSheetRow($record['data'], listed: false);
                if ($row !== null) {
                    $rows[] = $row;
                }
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, ?string>  $d  satu baris sheet (header huruf kecil, spasi menjadi garis bawah)
     * @return array<string, mixed>|null
     */
    private function fromSheetRow(array $d, bool $listed): ?array
    {
        $clean = fn (?string $v): ?string => ($v === null || trim($v) === '' || trim($v) === '-') ? null : trim($v);
        $num = fn (string $key): float|int|null => is_numeric($d[$key] ?? null) ? $d[$key] + 0 : null;

        $front = $clean($d['gelar_depan'] ?? null);
        $back = $clean($d['gelar_belakang'] ?? null);
        $full = $clean($d['nama_lengkap'] ?? null);
        $short = $clean($d['nama'] ?? null);

        // Nama bersih: NAMA LENGKAP tanpa gelar depan/belakang; bila tidak ada, NAMA (HURUF BESAR) dijadikan huruf judul.
        $name = $full;
        if ($name !== null) {
            if ($front !== null && str_starts_with($name, $front)) {
                $name = trim(substr($name, strlen($front)));
            }
            if ($back !== null && str_ends_with($name, $back)) {
                $name = rtrim(trim(substr($name, 0, -strlen($back))), ',');
            }
            $name = trim($name);
        }
        if (($name === null || $name === '') && $short !== null) {
            $name = mb_convert_case(mb_strtolower($short), MB_CASE_TITLE, 'UTF-8');
        }
        if ($name === null || $name === '') {
            return null;
        }

        $status = mb_strtolower((string) ($d['status_aktif'] ?? ''));

        return [
            'sintaId' => $clean($d['sintaid'] ?? null),
            'name' => $name,
            'slugAuto' => true,
            'titleFront' => $front,
            'titleBack' => $back,
            'studyProgram' => $clean($d['prodi'] ?? null),
            'education' => $clean($d['pendidikan_terakhir'] ?? null),
            'academicRank' => $clean($d['jabatan_fungsional'] ?? null),
            // Dosen di daftar resmi tampil publik kecuali SINTA menyatakan nonaktif; yang di luar daftar selalu tersembunyi.
            'isActive' => $listed && $status !== 'non active',
            'sintaScoreOverall' => $num('sinta_score_overall_(versi_3)'),
            'sintaScore3Yr' => $num('sinta_score_3yr_(versi_3)'),
            'scopusDocs' => $num('dokumen_scopus'),
            'scopusCitations' => $num('sitasi_scopus'),
            'scopusHIndex' => $num('h-index_scopus'),
            'gsDocs' => $num('dokumen_gs'),
            'gsCitations' => $num('sitasi_gs'),
            'gsHIndex' => $num('h-index_gs'),
            'wosDocs' => $num('dokumen_wos'),
            'wosCitations' => $num('sitasi_wos'),
            'wosHIndex' => $num('h-index_wos'),
            'garudaDocs' => $num('dokumen_garuda'),
        ];
    }

    /** @param  array<string, int>  $owners  slug => id pemilik; diperbarui oleh pemanggil */
    private function uniqueSlug(string $base, array $owners, ?int $ownerId): string
    {
        $slug = $base;
        $i = 2;
        while (isset($owners[$slug]) && $owners[$slug] !== $ownerId) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
