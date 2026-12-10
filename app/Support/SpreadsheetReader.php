<?php

declare(strict_types=1);

namespace App\Support;

use SimpleXMLElement;
use ZipArchive;

/**
 * Pembaca tabel sederhana untuk impor massal: .xlsx (lewat ZipArchive + SimpleXML, tanpa
 * pustaka tambahan) dan .csv. Baris pertama yang berisi dianggap header; kolom dikenali menurut
 * nama header (huruf kecil, spasi menjadi garis bawah). Baris kosong dan baris contoh
 * (kolom "no" berisi CONTOH) dilewati.
 */
final class SpreadsheetReader
{
    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** Batas ukuran XML hasil ekstrak, melindungi dari berkas zip yang membengkak. */
    private const MAX_XML_BYTES = 50_000_000;

    /**
     * @return array{header: array<int, string>, rows: array<int, array{row: int, data: array<string, ?string>}>}
     */
    public function read(string $path, string $extension, string $sheetName = 'Karya', ?string $headerFirstCell = null): array
    {
        $table = match (strtolower($extension)) {
            'xlsx' => $this->readXlsx($path, $sheetName),
            'csv' => $this->readCsv($path),
            default => throw new ImportFileException('Format file tidak didukung. Gunakan .xlsx atau .csv.'),
        };

        return $this->toRecords($table, $headerFirstCell);
    }

    /** Nama sheet pada file .xlsx, untuk memeriksa apakah sheet opsional ada sebelum membacanya. @return array<int, string> */
    public function sheetNames(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new ImportFileException('File Excel tidak bisa dibuka. Pastikan formatnya .xlsx yang valid.');
        }

        try {
            $workbook = $this->loadXml($this->entry($zip, 'xl/workbook.xml'));
            $names = [];
            foreach ($workbook->sheets->sheet as $sheet) {
                $names[] = (string) $sheet['name'];
            }

            return $names;
        } finally {
            $zip->close();
        }
    }

    // ---- xlsx -----------------------------------------------------------------------

    /** @return array<int, array<int, ?string>> baris => (kolom => nilai) */
    private function readXlsx(string $path, string $sheetName): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new ImportFileException('Ekstensi PHP "zip" belum aktif sehingga file .xlsx tidak bisa dibaca. Aktifkan extension=zip di php.ini, atau simpan file sebagai .csv.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new ImportFileException('File Excel tidak bisa dibuka. Pastikan formatnya .xlsx yang valid.');
        }

        try {
            $sheetPath = $this->locateSheet($zip, $sheetName);
            $shared = $this->readSharedStrings($zip);
            $xml = $this->loadXml($this->entry($zip, $sheetPath));

            $table = [];
            foreach ($xml->sheetData->row as $row) {
                $rowNo = (int) $row['r'];
                $cells = [];
                $next = 0;
                foreach ($row->c as $cell) {
                    $ref = (string) $cell['r'];
                    $col = $ref !== '' ? $this->columnIndex($ref) : $next;
                    $next = $col + 1;
                    $cells[$col] = $this->cellValue($cell, $shared);
                }
                $table[$rowNo > 0 ? $rowNo : count($table) + 1] = $cells;
            }

            return $table;
        } finally {
            $zip->close();
        }
    }

    private function locateSheet(ZipArchive $zip, string $wanted): string
    {
        $workbook = $this->loadXml($this->entry($zip, 'xl/workbook.xml'));
        $rels = $this->loadXml($this->entry($zip, 'xl/_rels/workbook.xml.rels'));

        $targets = [];
        foreach ($rels->Relationship as $rel) {
            $targets[(string) $rel['Id']] = (string) $rel['Target'];
        }

        $sheets = [];
        foreach ($workbook->sheets->sheet as $sheet) {
            $rid = (string) ($sheet->attributes(self::NS_REL)['id'] ?? '');
            if (isset($targets[$rid])) {
                $sheets[(string) $sheet['name']] = $targets[$rid];
            }
        }

        if ($sheets === []) {
            throw new ImportFileException('File Excel tidak berisi sheet.');
        }

        $target = null;
        foreach ($sheets as $name => $t) {
            if (mb_strtolower(trim((string) $name)) === mb_strtolower($wanted)) {
                $target = $t;
            }
        }
        if ($target === null) {
            if (count($sheets) !== 1) {
                throw new ImportFileException("Sheet \"{$wanted}\" tidak ditemukan. Gunakan template dari halaman impor.");
            }
            $target = reset($sheets);
        }

        return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
    }

    /** @return array<int, string> */
    private function readSharedStrings(ZipArchive $zip): array
    {
        if ($zip->statName('xl/sharedStrings.xml') === false) {
            return [];
        }

        $xml = $this->loadXml($this->entry($zip, 'xl/sharedStrings.xml'));
        $strings = [];
        foreach ($xml->si as $si) {
            $strings[] = $this->richText($si);
        }

        return $strings;
    }

    /** Teks sebuah <si>/<is>: satu <t>, atau gabungan beberapa <r><t>. */
    private function richText(SimpleXMLElement $node): string
    {
        if (isset($node->t)) {
            return (string) $node->t;
        }

        $text = '';
        foreach ($node->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    /** @param  array<int, string>  $shared */
    private function cellValue(SimpleXMLElement $cell, array $shared): ?string
    {
        $type = (string) $cell['t'];

        $value = match ($type) {
            's' => $shared[(int) $cell->v] ?? null,
            'inlineStr' => isset($cell->is) ? $this->richText($cell->is) : null,
            'str' => (string) $cell->v,
            'b' => ((string) $cell->v) === '1' ? 'TRUE' : 'FALSE',
            'e' => null,
            default => $this->number((string) $cell->v),
        };

        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }

    private function number(string $raw): ?string
    {
        if ($raw === '' || ! is_numeric($raw)) {
            return $raw === '' ? null : $raw;
        }

        $n = (float) $raw;

        return floor($n) === $n && abs($n) < 1e15 ? (string) (int) $n : (string) $n;
    }

    /** "AB12" -> 27 (indeks kolom mulai dari 0). */
    private function columnIndex(string $ref): int
    {
        $letters = strtoupper((string) preg_replace('/[^A-Za-z]/', '', $ref));
        $index = 0;
        foreach (str_split($letters) as $char) {
            $index = $index * 26 + (ord($char) - 64);
        }

        return max(0, $index - 1);
    }

    private function entry(ZipArchive $zip, string $name): string
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            throw new ImportFileException("Isi file Excel tidak lengkap ({$name} tidak ditemukan).");
        }
        if ($stat['size'] > self::MAX_XML_BYTES) {
            throw new ImportFileException('File Excel terlalu besar untuk diproses.');
        }

        $data = $zip->getFromName($name);
        if ($data === false) {
            throw new ImportFileException('File Excel rusak dan tidak bisa dibaca.');
        }

        return $data;
    }

    private function loadXml(string $data): SimpleXMLElement
    {
        // Dokumen xlsx yang sah tidak memakai DOCTYPE; menolaknya menutup celah entitas XML berbahaya.
        if (stripos($data, '<!DOCTYPE') !== false) {
            throw new ImportFileException('File Excel tidak valid.');
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($data, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            throw new ImportFileException('File Excel rusak dan tidak bisa dibaca.');
        }

        return $xml;
    }

    // ---- csv ------------------------------------------------------------------------

    /** @return array<int, array<int, ?string>> */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new ImportFileException('File CSV tidak bisa dibuka.');
        }

        try {
            $first = (string) fgets($handle);
            rewind($handle);
            $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';

            $table = [];
            $n = 0;
            while (($line = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                $n++;
                if ($line === [null]) {
                    continue;
                }
                $cells = [];
                foreach ($line as $i => $value) {
                    $value = (string) $value;
                    if ($n === 1 && $i === 0) {
                        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
                    }
                    if (! mb_check_encoding($value, 'UTF-8')) {
                        $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
                    }
                    $value = trim($value);
                    $cells[$i] = $value === '' ? null : $value;
                }
                $table[$n] = $cells;
            }

            return $table;
        } finally {
            fclose($handle);
        }
    }

    // ---- tabel -> catatan -----------------------------------------------------------

    /**
     * @param  array<int, array<int, ?string>>  $table
     * @return array{header: array<int, string>, rows: array<int, array{row: int, data: array<string, ?string>}>}
     */
    private function toRecords(array $table, ?string $headerFirstCell = null): array
    {
        ksort($table);

        $headerRow = null;
        $header = [];
        foreach ($table as $no => $cells) {
            $filled = array_filter($cells, fn ($v) => $v !== null);
            // Ekspor SINTA punya baris judul di atas header; $headerFirstCell menandai baris header sebenarnya.
            $isHeader = $headerFirstCell === null
                ? $filled !== []
                : $filled !== [] && mb_strtolower(trim((string) reset($filled))) === mb_strtolower($headerFirstCell);
            if ($isHeader) {
                $headerRow = $no;
                foreach ($cells as $i => $value) {
                    if ($value !== null) {
                        $header[$i] = str_replace(' ', '_', mb_strtolower(trim($value)));
                    }
                }
                break;
            }
        }

        if ($headerRow === null) {
            throw new ImportFileException('File kosong: baris header tidak ditemukan.');
        }

        $records = [];
        foreach ($table as $no => $cells) {
            if ($no <= $headerRow) {
                continue;
            }

            $data = [];
            $any = false;
            foreach ($header as $i => $name) {
                $value = $cells[$i] ?? null;
                $data[$name] = $value;
                $any = $any || $value !== null;
            }

            if (! $any || mb_strtolower((string) ($data['no'] ?? '')) === 'contoh') {
                continue;
            }

            $records[] = ['row' => $no, 'data' => $data];
        }

        return ['header' => array_values($header), 'rows' => $records];
    }
}
