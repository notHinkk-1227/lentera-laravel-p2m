<?php

declare(strict_types=1);

namespace App\Enums;

/** Jenis halaman publik yang kunjungannya dicatat di tabel page_views. */
enum PageViewSubject: string
{
    case Work = 'work';
    case Author = 'author';
}
