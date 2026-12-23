<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Jenis halaman publik yang kunjungannya dicatat di tabel page_views. Site adalah kunjungan situs
 * secara keseluruhan (satu baris per hari dengan subject_id SITE_ID), bukan satu halaman tertentu.
 */
enum PageViewSubject: string
{
    public const SITE_ID = 0;

    case Work = 'work';
    case Author = 'author';
    case Site = 'site';
}
