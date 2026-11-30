<?php

declare(strict_types=1);

namespace App\Repositories\Concerns;

/**
 * Pencarian "mengandung" yang aman di SQL Server: wildcard LIKE milik pengguna (% _ [)
 * dinetralkan supaya input "%" tidak mencocokkan semua baris.
 * Pakai bersama: whereRaw("kolom LIKE ? ESCAPE '\\'", [$this->likeContains($term)]).
 */
trait EscapesLike
{
    protected function escapeLike(string $term): string
    {
        return str_replace(['\\', '%', '_', '['], ['\\\\', '\\%', '\\_', '\\['], $term);
    }

    protected function likeContains(string $term): string
    {
        return '%'.$this->escapeLike($term).'%';
    }
}
