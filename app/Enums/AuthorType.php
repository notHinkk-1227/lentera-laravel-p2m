<?php

declare(strict_types=1);

namespace App\Enums;

enum AuthorType: string
{
    case Dosen = 'DOSEN';
    case Mahasiswa = 'MAHASISWA';
    case Eksternal = 'EKSTERNAL';

    public function label(): string
    {
        return match ($this) {
            self::Dosen => 'Dosen',
            self::Mahasiswa => 'Mahasiswa',
            self::Eksternal => 'Eksternal',
        };
    }
}
