<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\ImportFileException;
use App\Support\SpreadsheetReader;

/**
 * Membaca ekspor mentah SINTA "Export Book" dan "Export IPR" (HKI) menjadi baris karya dengan
 * bentuk yang dikenal WorkImportService::planRows(). Jenis file dikenali dari kolom headernya
 * (ISBN untuk buku, NOMOR_PERMOHONAN untuk HKI), bukan dari nama file. Tidak ada kolom ekspor
 * yang dibuang: semuanya masuk ke judul, kunci, teks penulis, atau teks rincian (detail).
 */
final class SintaExportReader
{
    public const BOOK = 'BUKU';

    public const IPR = 'HKI';

    private const MAX_DETAIL = 2000;

    private const LABEL_FILING = 'Tgl Pengajuan: ';

    private const LABEL_RECEIVED = 'Tgl Diterima: ';

    private const LABEL_PUBLICATION_NO = 'No. Publikasi: ';

    private const LABEL_PUBLICATION_DATE = 'Tgl Publikasi: ';

    /**
     * Bagian rincian HKI yang disimpan lengkap tetapi tidak ditampilkan di daftar karya profil dosen
     * (lihat App\Support\WorkDetail), supaya tampilannya ringkas.
     */
    public const EXTRA_LABELS = [self::LABEL_FILING, self::LABEL_RECEIVED, self::LABEL_PUBLICATION_NO, self::LABEL_PUBLICATION_DATE];

    /** Status SINTA yang dikenal. Nilai lain (mis. "buku", "penulis") salah isi di SINTA dan tidak dipakai. */
    private const KNOWN_STATUS = [
        'published' => 'Terbit',
        'terbit' => 'Terbit',
        'diterima' => 'Diterima',
        'granted' => 'Granted',
        'terdaftar' => 'Terdaftar',
        'berlaku' => 'Berlaku',
        'tercatat' => 'Tercatat',
    ];

    public function __construct(private readonly SpreadsheetReader $reader) {}

    /**
     * @return array{name: string, kind: string, years: array<int, int>, rows: array<int, array<string, mixed>>, skipped: array<int, array{row: int, message: string}>, unknown_status: int}
     *
     * @throws ImportFileException bila file bukan ekspor Book/IPR SINTA atau tidak bisa dibaca
     */
    public function read(string $path, string $extension, string $name): array
    {
        $extension = strtolower($extension);
        $sheet = 'Karya';
        if ($extension === 'xlsx') {
            $sheet = $this->reader->sheetNames($path)[0] ?? $sheet;
        }

        // Ekspor SINTA punya beberapa baris judul di atas; header sebenarnya diawali kolom "NO".
        $table = $this->reader->read($path, $extension, $sheet, 'NO');
        $header = $table['header'];

        if (in_array('nomor_permohonan', $header, true)) {
            $kind = self::IPR;
            $required = ['tahun_permohonan', 'nomor_permohonan', 'title'];
        } elseif (in_array('isbn', $header, true)) {
            $kind = self::BOOK;
            $required = ['tahun_terbit', 'isbn', 'title'];
        } else {
            throw new ImportFileException("File \"{$name}\" bukan ekspor Book atau IPR dari SINTA (kolom ISBN atau NOMOR_PERMOHONAN tidak ditemukan).");
        }

        $missing = array_values(array_diff($required, $header));
        if ($missing !== []) {
            throw new ImportFileException("File \"{$name}\": kolom wajib tidak ada: ".implode(', ', array_map('strtoupper', $missing)).'.');
        }

        $rows = [];
        $skipped = [];
        $years = [];
        $unknownStatus = 0;

        foreach ($table['rows'] as $record) {
            $built = $kind === self::BOOK ? $this->book($record['data']) : $this->ipr($record['data']);

            if (is_string($built)) {
                $skipped[] = ['row' => $record['row'], 'message' => $built];

                continue;
            }

            if ($built['unknownStatus']) {
                $unknownStatus++;
            }
            unset($built['unknownStatus']);

            $built['fileName'] = $name;
            $built['line'] = $record['row'];
            $years[$built['year']] = $built['year'];
            $rows[] = $built;
        }

        sort($years);

        return [
            'name' => $name,
            'kind' => $kind,
            'years' => array_values($years),
            'rows' => $rows,
            'skipped' => $skipped,
            'unknown_status' => $unknownStatus,
        ];
    }

    /**
     * Satu baris Export Book. Rincian: kategori, penerbit, kota, ISBN, dan jumlah halaman.
     *
     * @param  array<string, ?string>  $d
     * @return array<string, mixed>|string baris siap rencana, atau pesan alasan dilewati
     */
    private function book(array $d): array|string
    {
        $isbn = (string) preg_replace('/[\s\-]+/', '', $this->clean($d['isbn'] ?? null));
        $title = $this->clean($d['title'] ?? null);
        $year = $this->year($d['tahun_terbit'] ?? null);

        if ($isbn === '') {
            return 'ISBN kosong, buku tidak bisa diidentifikasi.';
        }
        if ($title === '') {
            return 'Judul kosong.';
        }
        if ($year === null) {
            return 'Tahun terbit tidak valid.';
        }

        $parts = [$this->titleCase($d['kategori'] ?? null) ?: 'Lainnya'];
        $this->add($parts, 'Penerbit: ', $d['penerbit'] ?? null);
        $this->add($parts, '', $d['tempat_terbit'] ?? null);
        $parts[] = 'ISBN '.$isbn;
        $page = $this->clean($d['page'] ?? null);
        if ($page !== '') {
            $parts[] = $page.' hlm';
        }

        return [
            'externalKey' => 'BUKU:'.$isbn,
            'kind' => self::BOOK,
            'year' => $year,
            'title' => $title,
            'detail' => mb_substr(implode(' · ', $parts), 0, self::MAX_DETAIL),
            'authorsText' => $this->clean($d['author'] ?? null) ?: null,
            'authorNames' => [],
            'unknownStatus' => false,
        ];
    }

    /**
     * Satu baris Export IPR. Rincian memuat seluruh kolom selain judul, tahun, nomor permohonan,
     * dan inventor (inventor disimpan sebagai teks penulis).
     *
     * @param  array<string, ?string>  $d
     * @return array<string, mixed>|string
     */
    private function ipr(array $d): array|string
    {
        $number = $this->clean($d['nomor_permohonan'] ?? null);
        $title = $this->clean($d['title'] ?? null);
        $year = $this->year($d['tahun_permohonan'] ?? null);

        if ($number === '') {
            return 'Nomor permohonan kosong, HKI tidak bisa diidentifikasi.';
        }
        if ($title === '') {
            return 'Judul kosong.';
        }
        if ($year === null) {
            return 'Tahun permohonan tidak valid.';
        }

        $rawStatus = $this->clean($d['status'] ?? null);
        $status = self::KNOWN_STATUS[mb_strtolower($rawStatus)] ?? null;

        $parts = [$this->titleCase($d['kategori'] ?? null) ?: 'Lainnya'];
        if ($status !== null) {
            $parts[] = 'Status: '.$status;
        }
        $this->add($parts, 'Pemegang: ', $d['pemegang_paten'] ?? null);
        $this->add($parts, 'No. Registrasi: ', $d['no_registrasi'] ?? null);
        $this->add($parts, 'Tgl Registrasi: ', $d['tgl_registrasi'] ?? null);
        $this->add($parts, self::LABEL_FILING, $d['filing_date'] ?? null);
        $this->add($parts, self::LABEL_RECEIVED, $d['reception_date'] ?? null);
        $this->add($parts, self::LABEL_PUBLICATION_NO, $d['no_publikasi'] ?? null);
        $this->add($parts, self::LABEL_PUBLICATION_DATE, $d['tgl_publikasi'] ?? null);

        return [
            'externalKey' => 'HKI:'.$number,
            'kind' => self::IPR,
            'year' => $year,
            'title' => $title,
            'detail' => mb_substr(implode(' · ', $parts), 0, self::MAX_DETAIL),
            'authorsText' => $this->clean($d['inventor'] ?? null) ?: null,
            'authorNames' => [],
            'unknownStatus' => $rawStatus !== '' && $status === null,
        ];
    }

    /** @param  array<int, string>  $parts */
    private function add(array &$parts, string $label, ?string $value): void
    {
        $value = $this->clean($value);
        if ($value !== '') {
            $parts[] = $label.$value;
        }
    }

    /** Teks rapi: spasi berulang dirapatkan, dan isian "None" dari SINTA dianggap kosong. */
    private function clean(?string $value): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return strcasecmp($value, 'none') === 0 ? '' : $value;
    }

    private function titleCase(?string $value): string
    {
        return mb_convert_case($this->clean($value), MB_CASE_TITLE, 'UTF-8');
    }

    private function year(?string $value): ?int
    {
        $year = $this->clean($value);

        return preg_match('/^(19|20)\d{2}$/', $year) === 1 ? (int) $year : null;
    }
}
