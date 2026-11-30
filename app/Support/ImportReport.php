<?php

declare(strict_types=1);

namespace App\Support;

/** Hasil impor (atau pratinjau impor): satu catatan per baris data di file. */
final class ImportReport
{
    public const OK = 'ok';

    public const DUPLICATE = 'duplicate';

    public const ERROR = 'error';

    /** @var array<int, array{row: int, title: string, status: string, messages: array<int, string>}> */
    public array $items = [];

    /** @param  array<int, string>  $messages */
    public function add(int $row, string $title, string $status, array $messages = []): void
    {
        $this->items[] = ['row' => $row, 'title' => $title, 'status' => $status, 'messages' => $messages];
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

    public function duplicates(): int
    {
        return $this->count(self::DUPLICATE);
    }

    public function errors(): int
    {
        return $this->count(self::ERROR);
    }
}
