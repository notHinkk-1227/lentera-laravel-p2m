<?php

declare(strict_types=1);

namespace App\Enums;

enum Region: string
{
    case Lokal = 'LOKAL';
    case Regional = 'REGIONAL';
    case Nasional = 'NASIONAL';
    case Internasional = 'INTERNASIONAL';

    public function label(): string
    {
        return match ($this) {
            self::Lokal => 'Lokal',
            self::Regional => 'Regional',
            self::Nasional => 'Nasional',
            self::Internasional => 'Internasional',
        };
    }
}
