<?php

declare(strict_types=1);

namespace App\Enums;

/** Dari mana sebuah karya masuk: diinput admin, impor Excel, atau ekspor SINTA. */
enum WorkSource: string
{
    case Manual = 'MANUAL';
    case Excel = 'EXCEL';
    case Sinta = 'SINTA';
}
