<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AuthorType;
use App\Models\Author;
use App\Models\AuthorAlias;
use App\Support\AuthorMatch;
use App\Support\AuthorName;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya tempat yang memutuskan "nama ini orang yang mana". Dipakai input satuan, impor
 * Excel, impor SINTA, dan perintah perbaikan, sehingga aturannya sama di mana pun:
 *
 *  1. alias yang sudah dikenal      -> orang itu
 *  2. nama (tanpa gelar) sama persis -> orang itu bila tunggal; bila kembar, dosen diutamakan, lalu dosen
 *     yang profilnya tampil publik (dua SINTA ID dengan nama sama: yang di daftar resmi yang dipakai)
 *  3. permintaan DOSEN: cocokkan dengan dosen yang sudah ada walau urutan nama berbeda, ada
 *     singkatan (A. Wijaya), nama tengah dihilangkan, atau salah ketik kecil. Bila kandidatnya
 *     tunggal dipakai dan dicatat sebagai alias (origin AUTO); bila lebih dari satu: AMBIGUOUS.
 *  4. selain itu dibuat sebagai penulis baru.
 *
 * Aturan keras: tidak pernah menebak di antara beberapa kandidat.
 */
final class AuthorResolver
{
    /** Ambang kemiripan teks (persen) untuk salah ketik kecil pada dosen. */
    private const SIMILARITY = 92.0;

    /** @var array<string, array<int, array{id:int, type:string, lecturer:bool, public:bool}>>|null name_key => penulis */
    private ?array $byKey = null;

    /** @var array<string, int> alias_key => author_id */
    private array $aliases = [];

    /** @var array<int, array{id:int, key:string, tokens:array<int,string>, name:string}> */
    private array $lecturers = [];

    /**
     * @param  bool  $create  false = jangan membuat penulis baru (hasil CREATED berisi author null)
     * @param  bool  $learn  false = jangan mencatat alias otomatis (untuk pratinjau/dry-run yang tidak boleh menulis)
     */
    public function resolve(string $name, AuthorType $type, ?string $affiliation = null, bool $create = true, bool $learn = true): AuthorMatch
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        $key = AuthorName::normalize($name);
        if ($key === '') {
            return new AuthorMatch(null, AuthorMatch::AMBIGUOUS, []);
        }
        $this->load();

        if (isset($this->aliases[$key])) {
            return new AuthorMatch(Author::query()->find($this->aliases[$key]), AuthorMatch::ALIAS);
        }

        $same = $this->byKey[$key] ?? [];
        $sameType = array_values(array_filter($same, fn (array $row): bool => $row['type'] === $type->value));
        if (count($sameType) > 1) {
            $lecturers = array_values(array_filter($sameType, fn (array $row): bool => $row['lecturer']));
            $sameType = count($lecturers) === 1 ? $lecturers : $sameType;
            if (count($sameType) > 1) {
                $public = array_values(array_filter($sameType, fn (array $row): bool => $row['public']));
                $sameType = count($public) === 1 ? $public : $sameType;
            }
        }
        if (count($sameType) === 1) {
            return new AuthorMatch(Author::query()->find($sameType[0]['id']), AuthorMatch::EXACT);
        }
        if (count($sameType) > 1) {
            return new AuthorMatch(null, AuthorMatch::AMBIGUOUS, $this->namesOf($sameType));
        }

        if ($type === AuthorType::Dosen) {
            $near = $this->nearLecturers($key);
            if (count($near) === 1) {
                $author = Author::query()->find($near[0]['id']);
                if ($author !== null) {
                    if ($learn) {
                        $this->learn($author, $name, 'AUTO');
                    }

                    return new AuthorMatch($author, AuthorMatch::FUZZY);
                }
            }
            if (count($near) > 1) {
                return new AuthorMatch(null, AuthorMatch::AMBIGUOUS, array_column($near, 'name'));
            }
        }

        if (! $create) {
            return new AuthorMatch(null, AuthorMatch::CREATED);
        }

        $author = Author::create(['name' => $name, 'type' => $type->value, 'affiliation' => $affiliation]);
        $this->byKey[$key][] = ['id' => $author->id, 'type' => $type->value, 'lecturer' => false, 'public' => false];

        return new AuthorMatch($author, AuthorMatch::CREATED, [], $type === AuthorType::Dosen);
    }

    /** Catat bahwa $name adalah salah satu penulisan $author (tidak dobel, tidak menimpa alias orang lain). */
    public function learn(Author $author, string $name, string $origin): ?AuthorAlias
    {
        $this->load();
        $key = AuthorName::normalize($name);
        if ($key === '' || $key === $author->name_key || isset($this->aliases[$key])) {
            return null;
        }

        $alias = AuthorAlias::create(['author_id' => $author->id, 'alias' => mb_substr(trim($name), 0, 150), 'origin' => $origin]);
        $this->aliases[$alias->alias_key] = $author->id;

        return $alias;
    }

    /** Muat ulang indeks (setelah penulis digabung atau dosen diimpor di proses yang sama). */
    public function reset(): void
    {
        $this->byKey = null;
        $this->aliases = [];
        $this->lecturers = [];
    }

    private function load(): void
    {
        if ($this->byKey !== null) {
            return;
        }

        $this->byKey = [];
        $rows = DB::table('authors')
            ->leftJoin('lecturer_profiles', 'lecturer_profiles.author_id', '=', 'authors.id')
            ->get(['authors.id', 'authors.name', 'authors.name_key', 'authors.type', 'lecturer_profiles.author_id as profile_id', 'lecturer_profiles.is_public']);
        foreach ($rows as $row) {
            $isLecturer = $row->profile_id !== null;
            $this->byKey[(string) $row->name_key][] = ['id' => (int) $row->id, 'type' => (string) $row->type, 'lecturer' => $isLecturer, 'public' => $isLecturer && (bool) $row->is_public];
            if ($isLecturer) {
                $this->lecturers[(int) $row->id] = [
                    'id' => (int) $row->id,
                    'key' => (string) $row->name_key,
                    'tokens' => array_values(array_filter(explode(' ', (string) $row->name_key))),
                    'name' => (string) $row->name,
                ];
            }
        }

        $this->aliases = DB::table('author_aliases')->pluck('author_id', 'alias_key')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * Dosen yang kemungkinan orang yang sama dengan $key.
     *
     * @return array<int, array{id:int, key:string, tokens:array<int,string>, name:string}>
     */
    private function nearLecturers(string $key): array
    {
        $tokens = array_values(array_filter(explode(' ', $key)));
        $found = [];
        foreach ($this->lecturers as $lecturer) {
            if ($this->sameTokens($tokens, $lecturer['tokens'])
                || $this->sameWithoutInitials($tokens, $lecturer['tokens'])
                || $this->sameWithoutSpaces($key, $lecturer['key'])
                || $this->similar($key, $lecturer['key'], $tokens, $lecturer['tokens'])) {
                $found[] = $lecturer;
            }
        }

        return $found;
    }

    /**
     * @param  array<int, string>  $a
     * @param  array<int, string>  $b
     */
    private function sameTokens(array $a, array $b): bool
    {
        if (count($a) < 2 || count($b) < 2) {
            return false;
        }

        // Urutan nama berbeda: "Wijaya Andi" = "Andi Wijaya".
        $sa = $a;
        $sb = $b;
        sort($sa);
        sort($sb);
        if ($sa === $sb) {
            return true;
        }

        // Singkatan dan nama tengah dihilangkan.
        return $this->initialsCompatible($a, $b) || $this->orderedSubset($a, $b);
    }

    /**
     * Beda hanya inisial di antara kata: "R. Ait Novatiani" = "Ait Novatiani" (sisa kata minimal dua).
     *
     * @param  array<int, string>  $a
     * @param  array<int, string>  $b
     */
    private function sameWithoutInitials(array $a, array $b): bool
    {
        $strip = fn (array $tokens): array => array_values(array_filter($tokens, fn (string $t): bool => mb_strlen($t) > 1));
        $sa = $strip($a);
        $sb = $strip($b);

        return count($sa) >= 2 && $sa === $sb;
    }

    /** Beda hanya spasi atau apostrof: "Robertus Arynovianto" = "Robertus Ary Novianto", "Saadah" = "Sa'adah". */
    private function sameWithoutSpaces(string $a, string $b): bool
    {
        $ca = str_replace(' ', '', $a);

        return mb_strlen($ca) >= 6 && $ca === str_replace(' ', '', $b);
    }

    /**
     * Jumlah kata sama; tiap pasangan sama persis atau salah satunya inisial dari yang lain
     * ("a wijaya" ~ "andi wijaya"), dengan sekurang-kurangnya satu kata utuh yang sama.
     *
     * @param  array<int, string>  $a
     * @param  array<int, string>  $b
     */
    private function initialsCompatible(array $a, array $b): bool
    {
        if (count($a) !== count($b)) {
            return false;
        }
        $full = 0;
        foreach ($a as $i => $x) {
            $y = $b[$i];
            if ($x === $y) {
                $full += mb_strlen($x) > 1 ? 1 : 0;
            } elseif (! ((mb_strlen($x) === 1 && str_starts_with($y, $x)) || (mb_strlen($y) === 1 && str_starts_with($x, $y)))) {
                return false;
            }
        }

        return $full >= 1;
    }

    /**
     * Kata pada nama yang lebih pendek (min. 2) muncul berurutan pada nama yang lebih panjang
     * dengan kata pertama dan terakhir sama: "andi wijaya" ~ "andi pratama wijaya".
     *
     * @param  array<int, string>  $a
     * @param  array<int, string>  $b
     */
    private function orderedSubset(array $a, array $b): bool
    {
        [$short, $long] = count($a) <= count($b) ? [$a, $b] : [$b, $a];
        if (count($short) < 2 || count($short) === count($long)) {
            return false;
        }
        if ($short[0] !== $long[0] || end($short) !== end($long)) {
            return false;
        }

        $position = 0;
        foreach ($short as $word) {
            $found = array_search($word, array_slice($long, $position), true);
            if ($found === false) {
                return false;
            }
            $position += $found + 1;
        }

        return true;
    }

    /**
     * Salah ketik kecil: jumlah kata sama dan teks sangat mirip.
     *
     * @param  array<int, string>  $ta
     * @param  array<int, string>  $tb
     */
    private function similar(string $a, string $b, array $ta, array $tb): bool
    {
        if (count($ta) < 2 || count($ta) !== count($tb)) {
            return false;
        }
        similar_text($a, $b, $percent);

        return $percent >= self::SIMILARITY;
    }

    /**
     * @param  array<int, array{id:int, type:string, lecturer:bool, public:bool}>  $rows
     * @return array<int, string>
     */
    private function namesOf(array $rows): array
    {
        return Author::query()->whereIn('id', array_column($rows, 'id'))->pluck('name')->all();
    }
}
