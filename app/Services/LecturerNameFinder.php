<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Author;
use Illuminate\Support\Str;

/**
 * Mencari dosen yang namanya muncul di dalam teks penulis bebas (mis. kolom AUTHOR/INVENTOR
 * ekspor SINTA). Teks itu tidak rapi: pemisahnya campur, ada gelar, "[dan 5 lainnya]", dan nama
 * yang menempel tanpa pemisah. Karena itu yang dicari bukan "nama di teks", melainkan "nama dosen
 * yang sudah terdata di dalam teks". Aturannya:
 *  - Nama dibandingkan sebagai deretan kata (tanpa gelar, huruf besar-kecil, aksen, dan inisial).
 *  - Nama dua kata atau lebih harus muncul berurutan; yang lebih panjang menang bila tumpang tindih
 *    (mis. "Rini Handayani Putri" tidak ikut menautkan "Rini Handayani").
 *  - Nama satu kata hanya cocok bila ia satu segmen utuh di antara pemisah, bukan potongan nama orang lain.
 *  - Nama yang dimiliki dua orang atau lebih tidak dipakai (tidak pernah ditebak) dan dilaporkan.
 */
final class LecturerNameFinder
{
    /** Gelar yang tidak ikut dicocokkan. */
    private const TITLES = ['prof', 'dr', 'drs', 'dra', 'ir', 'hj', 'apt', 'ns'];

    /** @var array<string, array<int, array{id: int, tokens: array<int, string>}>> kata pertama => kandidat nama panjang */
    private array $byFirst = [];

    /** @var array<string, int> nama satu kata => id penulis */
    private array $single = [];

    /** @var array<int, string> id penulis => nama */
    private array $names = [];

    /** @var array<int, string> */
    private array $duplicates = [];

    /**
     * @param  array<int, array{id: int, name: string, aliases?: array<int, string>}>  $lecturers
     */
    public function __construct(array $lecturers)
    {
        $owners = [];
        foreach ($lecturers as $lecturer) {
            $id = (int) $lecturer['id'];
            $this->names[$id] = (string) $lecturer['name'];

            foreach (array_merge([$lecturer['name']], $lecturer['aliases'] ?? []) as $variant) {
                $tokens = $this->nameTokens((string) $variant);
                if ($tokens !== []) {
                    $owners[implode(' ', $tokens)][$id] = true;
                }
            }
        }

        foreach ($owners as $key => $ids) {
            if (count($ids) > 1) {
                $this->duplicates[] = implode(' / ', array_map(fn (int $id): string => $this->names[$id], array_keys($ids)));

                continue;
            }

            $id = (int) array_key_first($ids);
            $tokens = explode(' ', (string) $key);
            if (count($tokens) === 1) {
                $this->single[$tokens[0]] = $id;
            } else {
                $this->byFirst[$tokens[0]][] = ['id' => $id, 'tokens' => $tokens];
            }
        }
    }

    /** Semua dosen (penulis yang punya profil, publik maupun tersembunyi) beserta alias yang sudah dikenal. */
    public static function fromDatabase(): self
    {
        $lecturers = Author::query()
            ->whereHas('lecturerProfile')
            ->with('aliases:id,author_id,alias')
            ->get(['id', 'name'])
            ->map(fn (Author $author): array => [
                'id' => (int) $author->id,
                'name' => (string) $author->name,
                'aliases' => $author->aliases->pluck('alias')->map(fn ($alias): string => (string) $alias)->all(),
            ])
            ->all();

        return new self($lecturers);
    }

    /**
     * @return array<int, array{id: int, name: string}> dosen yang ditemukan, urut kemunculan di teks
     */
    public function find(string $text): array
    {
        $tokens = self::tokens($text);
        $count = count($tokens);

        $spans = [];
        for ($i = 0; $i < $count; $i++) {
            foreach ($this->byFirst[$tokens[$i]] ?? [] as $candidate) {
                $length = count($candidate['tokens']);
                if ($i + $length <= $count && array_slice($tokens, $i, $length) === $candidate['tokens']) {
                    $spans[] = ['start' => $i, 'end' => $i + $length, 'id' => $candidate['id']];
                }
            }
        }

        // Yang lebih panjang didahulukan; yang tumpang tindih dengannya dibuang.
        usort($spans, fn (array $a, array $b): int => [$b['end'] - $b['start'], $a['start']] <=> [$a['end'] - $a['start'], $b['start']]);

        $taken = [];
        $byPosition = [];
        foreach ($spans as $span) {
            $overlaps = false;
            for ($k = $span['start']; $k < $span['end']; $k++) {
                if (isset($taken[$k])) {
                    $overlaps = true;

                    break;
                }
            }
            if ($overlaps) {
                continue;
            }
            for ($k = $span['start']; $k < $span['end']; $k++) {
                $taken[$k] = true;
            }
            $byPosition[$span['start']] = $span['id'];
        }
        ksort($byPosition);
        $ids = array_values($byPosition);

        // Nama satu kata: harus berdiri sendiri sebagai satu segmen.
        $segments = preg_split('/[;,\n&]+|\s+dan\s+/iu', $text);
        $segments = $segments === false ? [] : $segments;
        foreach ($segments as $segment) {
            $words = array_values(array_diff(self::tokens($segment), self::TITLES));
            if (count($words) === 1 && isset($this->single[$words[0]])) {
                $ids[] = $this->single[$words[0]];
            }
        }

        return array_map(
            fn (int $id): array => ['id' => $id, 'name' => $this->names[$id]],
            array_values(array_unique($ids)),
        );
    }

    /** Nama yang dimiliki lebih dari satu dosen sehingga tidak dipakai untuk menautkan. @return array<int, string> */
    public function duplicates(): array
    {
        return $this->duplicates;
    }

    /**
     * Kata-kata sebuah teks: huruf kecil, tanpa aksen dan tanda baca, tanpa inisial (kata satu huruf).
     *
     * @return array<int, string>
     */
    public static function tokens(string $text): array
    {
        $ascii = mb_strtolower(Str::ascii($text));
        $words = preg_split('/[^a-z0-9]+/', $ascii, -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter($words === false ? [] : $words, fn (string $word): bool => strlen($word) > 1));
    }

    /** @return array<int, string> */
    private function nameTokens(string $name): array
    {
        return array_values(array_diff(self::tokens($name), self::TITLES));
    }
}
