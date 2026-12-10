<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * Masalah pada file impor yang pesannya aman dan berguna bagi admin (format, kolom, jumlah baris).
 * Dipisah dari RuntimeException karena error database juga turunan RuntimeException, dan error
 * seperti itu harus tercatat di log, bukan tampil sebagai pesan file.
 */
final class ImportFileException extends RuntimeException {}
