<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AuthorType;
use App\Enums\WorkType;
use App\Models\Author;
use App\Models\Work;
use App\Repositories\AuthorRepository;
use App\Repositories\WorkRepository;
use App\Support\AuthorMatch;
use App\Support\ImportFileException;
use App\Support\SpreadsheetReader;
use App\Support\TitleKey;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Impor karya ke tabel works. plan() hanya membaca; apply() menyimpan. Dua bentuk file:
 *
 *  - JSON ekspor SINTA (penelitian, PkM, HKI, buku): dosen ditautkan lewat sintaIds, jadi impor dosen harus
 *    sudah dijalankan. Baris tanpa satu pun dosen yang dikenal dilewati.
 *  - Excel "Data BUKU & HKI": sheet Karya + work_contributors. Dosen ditautkan lewat nama (AuthorResolver);
 *    karya yang tidak punya dosen terdata TETAP masuk, dengan daftar penulis asli disimpan di authors_text.
 *
 * Satu karya hanya boleh ada satu baris. Tiap baris dicocokkan berurutan:
 *  1. external_key sama                     -> UPDATE karya itu (impor ulang tidak menggandakan)
 *  2. jenis+tahun+judul sama (penelitian dan PkM saja) -> LINK ke karya yang sudah ada (mis. dari impor Excel)
 *  3. selain itu                            -> CREATE karya baru
 * HKI dan buku tidak dicocokkan menurut judul: beberapa nomor HKI/ISBN berbeda boleh berjudul sama.
 */
class WorkImportService
{
    public const CREATE = 'create';

    public const UPDATE = 'update';

    public const LINK = 'link';

    public const SKIP = 'skip';

    private const MAX_TITLE = 500;

    private const MAX_KEY = 191;

    private const MAX_AUTHORS_TEXT = 2000;

    public function __construct(
        private readonly WorkRepository $works,
        private readonly AuthorRepository $authors,
        private readonly AuthorResolver $resolver,
    ) {}

    /**
     * @return array{items: array<int, array<string, mixed>>, linked: int, missing_from_file: int, new_authors: array<string, int>, fuzzy: array<string, string>, ambiguous: array<string, int>, without_authors: int}
     *
     * @throws ImportFileException bila file tidak bisa dibaca
     */
    public function plan(string $path): array
    {
        return $this->planRows($this->readRows($path));
    }

    /**
     * Rencana impor dari baris yang sudah dibaca (bentuk sama dengan hasil readRows()), sehingga
     * sumber lain, mis. ekspor mentah SINTA lewat HkiBukuImportService, memakai aturan yang sama.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{items: array<int, array<string, mixed>>, linked: int, missing_from_file: int, new_authors: array<string, int>, fuzzy: array<string, string>, ambiguous: array<string, int>, without_authors: int}
     */
    public function planRows(array $rows): array
    {
        $sintaToAuthor = $this->authors->mapSintaToId();
        $byKey = [];
        $byIdentity = [];
        foreach (Work::query()->get(['id', 'type', 'year', 'title_hash', 'external_key']) as $work) {
            if ($work->external_key !== null) {
                $byKey[mb_strtolower($work->external_key)] = $work->id;
            }
            if ($this->titleIsIdentity($work->type)) {
                $byIdentity[$work->type->value.'|'.$work->year.'|'.$work->title_hash] = $work->id;
            }
        }

        $items = [];
        $seenKeys = [];
        $seenIdentities = [];
        $linked = 0;
        $newAuthors = [];
        $fuzzy = [];
        $ambiguous = [];
        $withoutAuthors = 0;

        foreach ($rows as $row) {
            $key = trim((string) $row['externalKey']);
            $title = trim((string) $row['title']);
            $type = WorkType::fromSinta((string) $row['kind']);
            $year = (int) $row['year'];
            $authorsText = filled($row['authorsText'] ?? null) ? trim((string) $row['authorsText']) : null;

            // Penulis: dari SINTA ID (JSON) dan/atau nama (Excel). Pratinjau tidak menulis apa pun.
            $entries = [];
            foreach (array_values(array_unique(array_filter(array_map(
                fn ($sintaId): ?int => $sintaToAuthor[(string) $sintaId] ?? null,
                (array) ($row['sintaIds'] ?? []),
            )))) as $authorId) {
                $entries[] = ['name' => null, 'id' => $authorId];
            }
            foreach ((array) ($row['authorNames'] ?? []) as $name) {
                $match = $this->resolver->resolve((string) $name, AuthorType::Dosen, null, create: false, learn: false);
                if ($match->how === AuthorMatch::AMBIGUOUS) {
                    $ambiguous[(string) $name] = ($ambiguous[(string) $name] ?? 0) + 1;

                    continue;
                }
                if ($match->author === null) {
                    $newAuthors[(string) $name] = ($newAuthors[(string) $name] ?? 0) + 1;
                    $entries[] = ['name' => (string) $name, 'id' => null];

                    continue;
                }
                if ($match->how === AuthorMatch::FUZZY) {
                    $fuzzy[(string) $name] = $match->author->name;
                }
                $entries[] = ['name' => (string) $name, 'id' => $match->author->id, 'fuzzy' => $match->how === AuthorMatch::FUZZY];
            }
            // Penulis yang sama dari dua jalur dihitung sekali.
            $seen = [];
            $entries = array_values(array_filter($entries, function (array $entry) use (&$seen): bool {
                $id = $entry['id'] ?? 'n:'.$entry['name'];
                if (isset($seen[$id])) {
                    return false;
                }

                return $seen[$id] = true;
            }));

            $allowNoAuthors = $authorsText !== null || isset($row['authorNames']);
            if ($entries === []) {
                $withoutAuthors++;
            }

            // SQL Server membandingkan teks tanpa memedulikan huruf besar/kecil.
            $comparableKey = mb_strtolower($key);
            $identity = $type?->value.'|'.$year.'|'.TitleKey::hash($title);
            $identityApplies = $type !== null && $this->titleIsIdentity($type);

            $message = match (true) {
                isset($seenKeys[$comparableKey]) => 'Kunci karya muncul dua kali di file.',
                mb_strlen($key) > self::MAX_KEY => 'Kunci karya terlalu panjang.',
                $type === null => 'Jenis karya "'.$row['kind'].'" tidak dikenal.',
                mb_strlen($title) > self::MAX_TITLE => 'Judul lebih dari '.self::MAX_TITLE.' karakter.',
                isset($row['relevanceScore']) && (! is_numeric($row['relevanceScore']) || $row['relevanceScore'] < 0 || $row['relevanceScore'] > 100) => 'Skor relevansi harus berupa angka 0 sampai 100.',
                $entries === [] && ! $allowNoAuthors => 'Tidak ada dosen yang dikenal. Jalankan impor dosen lebih dulu.',
                $identityApplies && isset($seenIdentities[$identity]) => 'Jenis, tahun, dan judul sama dengan baris lain di file ini.',
                default => null,
            };
            $seenKeys[$comparableKey] = true;
            if ($message === null && $identityApplies) {
                $seenIdentities[$identity] = true;
            }

            $workId = null;
            $action = self::SKIP;
            if ($message === null) {
                if (isset($byKey[$comparableKey])) {
                    [$action, $workId] = [self::UPDATE, $byKey[$comparableKey]];
                } elseif ($identityApplies && isset($byIdentity[$identity])) {
                    [$action, $workId] = [self::LINK, $byIdentity[$identity]];
                    $linked++;
                } else {
                    $action = self::CREATE;
                }
            }

            $isPkm = $type === WorkType::Pkm;
            $items[] = [
                'action' => $action,
                'key' => $key,
                'title' => $title,
                'work_id' => $workId,
                'attributes' => [
                    'external_key' => $key,
                    'type' => $type?->value,
                    'year' => $year,
                    'title' => $title,
                    'detail' => $row['detail'] ?? null,
                    'authors_text' => $authorsText === null ? null : mb_substr($authorsText, 0, self::MAX_AUTHORS_TEXT),
                    // Roadmap bertulis dan skor relevansi hanya dikenal untuk PkM.
                    'roadmap_note' => $isPkm ? ($row['roadmap'] ?? null) : null,
                    'relevance_score' => $isPkm ? ($row['relevanceScore'] ?? null) : null,
                    'relevance_category' => $isPkm ? ($row['relevanceCategory'] ?? null) : null,
                ],
                'authors' => $entries,
                'author_ids' => array_values(array_filter(array_column($entries, 'id'))),
                'message' => $message,
            ];
        }

        arsort($newAuthors);
        arsort($ambiguous);

        return [
            'items' => $items,
            'linked' => $linked,
            'missing_from_file' => count(array_diff_key($byKey, $seenKeys)),
            'new_authors' => $newAuthors,
            'fuzzy' => $fuzzy,
            'ambiguous' => $ambiguous,
            'without_authors' => $withoutAuthors,
        ];
    }

    /** @param  array{items: array<int, array<string, mixed>>}  $plan */
    public function apply(array $plan): void
    {
        DB::transaction(function () use ($plan): void {
            foreach ($plan['items'] as $item) {
                if ($item['action'] === self::SKIP) {
                    continue;
                }

                // Nama yang belum punya penulis dibuat sekarang (sebagai DOSEN tanpa profil), lalu dipakai ulang.
                $authorIds = [];
                foreach ($item['authors'] as $entry) {
                    $id = $entry['id'];
                    // Penyatuan nama yang mirip dicatat sebagai alias (origin AUTO) supaya impor berikutnya langsung mengenalinya.
                    if ($id !== null && ($entry['fuzzy'] ?? false) && filled($entry['name'])) {
                        $author = Author::query()->find($id);
                        if ($author !== null) {
                            $this->resolver->learn($author, (string) $entry['name'], 'AUTO');
                        }
                    }
                    if ($id === null) {
                        $match = $this->resolver->resolve((string) $entry['name'], AuthorType::Dosen);
                        $id = $match->author?->id;
                    }
                    if ($id !== null && ! in_array($id, $authorIds, true)) {
                        $authorIds[] = $id;
                    }
                }

                $this->works->saveFromSinta($item['work_id'], $item['attributes'], $authorIds);
            }
        });

        Cache::forget(ResearchMatchService::CACHE_KEY);
    }

    /** Judul ikut menentukan identitas hanya untuk penelitian dan PkM. */
    private function titleIsIdentity(WorkType $type): bool
    {
        return $type === WorkType::Research || $type === WorkType::Pkm;
    }

    /** @return array<int, array<string, mixed>> */
    private function readRows(string $path): array
    {
        if (! is_file($path)) {
            throw new ImportFileException("File tidak ditemukan: {$path}");
        }

        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'xlsx') {
            return $this->readBookHkiSpreadsheet($path);
        }

        $rows = json_decode((string) file_get_contents($path), true);
        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new ImportFileException('Isi file harus berupa daftar karya dalam format JSON atau Excel "Data BUKU & HKI".');
        }

        foreach ($rows as $index => $row) {
            if (! is_array($row) || blank($row['externalKey'] ?? null) || blank($row['title'] ?? null) || blank($row['kind'] ?? null) || blank($row['year'] ?? null)) {
                throw new ImportFileException('Baris ke-'.($index + 1).' tidak punya externalKey, title, kind, atau year.');
            }
        }

        return $rows;
    }

    /**
     * Excel "Data BUKU & HKI": sheet Karya (satu baris satu karya) dan work_contributors
     * (pasangan karya-dosen menurut nama).
     *
     * @return array<int, array<string, mixed>>
     */
    private function readBookHkiSpreadsheet(string $path): array
    {
        $reader = new SpreadsheetReader;
        $works = $reader->read($path, 'xlsx', 'Karya')['rows'];

        $names = [];
        foreach ($reader->read($path, 'xlsx', 'work_contributors')['rows'] as $record) {
            $key = trim((string) ($record['data']['external_key'] ?? ''));
            $name = trim((string) ($record['data']['nama_dosen'] ?? ''));
            if ($key !== '' && $name !== '') {
                $names[$key][$name] = $name;
            }
        }

        $rows = [];
        foreach ($works as $record) {
            $d = $record['data'];
            foreach (['external_key', 'kind', 'year', 'title'] as $required) {
                if (blank($d[$required] ?? null)) {
                    throw new ImportFileException('Sheet Karya baris '.$record['row'].' tidak punya '.$required.'.');
                }
            }
            $key = trim((string) $d['external_key']);
            $rows[] = [
                'externalKey' => $key,
                'kind' => $d['kind'],
                'year' => $d['year'],
                'title' => $d['title'],
                'detail' => $d['detail'] ?? null,
                'authorsText' => $d['penulis_asli'] ?? null,
                'authorNames' => array_values($names[$key] ?? []),
            ];
        }

        return $rows;
    }
}
