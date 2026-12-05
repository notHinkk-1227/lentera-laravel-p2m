<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Hasil impor (atau pratinjau impor): satu catatan per baris data di file, ditambah catatan umum
 * (mis. nama yang disatukan karena mirip) yang tidak melekat pada satu baris.
 */
final class ImportReport
{
    public const OK = 'ok';

    public const DUPLICATE = 'duplicate';

    /** Dilewati karena tidak ada yang berubah atau kolomnya kosong (bukan kesalahan). */
    public const SKIPPED = 'skipped';

    public const ERROR = 'error';

    /** Perlu keputusan admin sebelum bisa disimpan (mis. nama dosen yang mirip dengan penulis lain). */
    public const REVIEW = 'review';

    /** @var array<int, array{row: int, title: string, status: string, messages: array<int, string>, suggestion: ?array{key: string, author_id: int, label: string}}> */
    public array $items = [];

    /** @var array<int, array{level: string, title: string, lines: array<int, string>}> */
    public array $notes = [];

    /**
     * @param  array<int, string>  $messages
     * @param  array{key: string, author_id: int, label: string}|null  $suggestion  usulan tautan untuk baris berstatus REVIEW
     */
    public function add(int $row, string $title, string $status, array $messages = [], ?array $suggestion = null): void
    {
        $this->items[] = ['row' => $row, 'title' => $title, 'status' => $status, 'messages' => $messages, 'suggestion' => $suggestion];
    }

    /**
     * @param  'info'|'warning'|'danger'  $level
     * @param  array<int, string>  $lines
     */
    public function addNote(string $level, string $title, array $lines = []): void
    {
        $this->notes[] = ['level' => $level, 'title' => $title, 'lines' => $lines];
    }

    public function total(): int
    {
        return count($this->items);
    }

    public function count(string $status): int
    {
        return count(array_filter($this->items, fn (array $item): bool => $item['status'] === $status));
    }

    public function ok(): int
    {
        return $this->count(self::OK);
    }

    /** Baris yang dilewati tanpa kesalahan: duplikat atau tidak berubah. */
    public function duplicates(): int
    {
        return $this->count(self::DUPLICATE) + $this->count(self::SKIPPED);
    }

    public function errors(): int
    {
        return $this->count(self::ERROR);
    }

    public function reviews(): int
    {
        return $this->count(self::REVIEW);
    }
}
