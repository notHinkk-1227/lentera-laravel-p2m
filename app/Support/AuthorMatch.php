<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Author;

/** Hasil AuthorResolver::resolve(): penulis yang dipakai dan bagaimana ia ditemukan. */
final class AuthorMatch
{
    public const ALIAS = 'alias';        // nama ini sudah pernah dipastikan milik orang tertentu

    public const EXACT = 'exact';        // nama (tanpa gelar) sama persis

    public const FUZZY = 'fuzzy';        // beda urutan/singkatan/salah ketik, tapi kandidat tunggal

    public const CREATED = 'created';    // belum ada, dibuat baru

    public const AMBIGUOUS = 'ambiguous'; // beberapa kandidat sama kuatnya; tidak ada yang dipilih

    /** @param  array<int, string>  $candidates  nama kandidat (hanya untuk AMBIGUOUS) */
    public function __construct(
        public readonly ?Author $author,
        public readonly string $how,
        public readonly array $candidates = [],
        public readonly bool $unverifiedLecturer = false,
    ) {}

    public function isAmbiguous(): bool
    {
        return $this->how === self::AMBIGUOUS;
    }
}
