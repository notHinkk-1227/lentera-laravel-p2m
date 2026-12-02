<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PublicationStat;
use App\Support\ImportFileException;
use App\Support\SpreadsheetReader;
use App\Support\TitleKey;
use Illuminate\Support\Facades\DB;

/**
 * Impor angka publikasi universitas dari ekspor SINTA (Scopus, Google Scholar, Web of Science), satu file per
 * sumber per tahun dengan nama export_{sumber}_publication_{tahun}_*.xlsx. Yang disimpan hanya angka per
 * tahun dan kategori, bukan daftar karyanya.
 *
 * Google Scholar mengekspor satu baris per dosen untuk karya yang sama, jadi jumlah baris lebih besar daripada
 * jumlah karya. "documents" menghitung judul unik; "rows_exported" menyimpan jumlah baris mentah supaya selisihnya
 * terlihat. Sitasi dihitung sekali per judul (nilai terbesar), bukan dijumlah per baris.
 */
class PublicationStatsImportService
{
    private const SOURCES = ['scopus' => 'SCOPUS', 'google' => 'GOOGLE', 'wos' => 'WOS'];

    /** Kolom kategori per sumber di file ekspor. */
    private const CATEGORY_COLUMN = ['SCOPUS' => 'quartile', 'GOOGLE' => 'accreditation', 'WOS' => 'core'];

    /**
     * @return array<int, array{source: string, year: int, category: string, documents: int, rows_exported: int, citations: int}>
     *
     * @throws ImportFileException
     */
    public function plan(string $folder): array
    {
        if (! is_dir($folder)) {
            throw new ImportFileException("Folder tidak ditemukan: {$folder}");
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() && preg_match('/export_(scopus|google|wos)_publication_(\d{4})/i', $file->getFilename(), $m) === 1 && strtolower($file->getExtension()) === 'xlsx') {
                $files[] = [self::SOURCES[strtolower($m[1])], (int) $m[2], $file->getPathname()];
            }
        }
        if ($files === []) {
            throw new ImportFileException('Tidak ada file export_{scopus|google|wos}_publication_{tahun}.xlsx di folder itu.');
        }
        usort($files, fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $rows = [];
        foreach ($files as [$source, $year, $path]) {
            foreach ($this->summarize($source, $year, $path) as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** @param  array<int, array<string, mixed>>  $plan */
    public function apply(array $plan): void
    {
        DB::transaction(function () use ($plan): void {
            foreach ($plan as $row) {
                PublicationStat::updateOrCreate(
                    ['source' => $row['source'], 'year' => $row['year'], 'category' => $row['category']],
                    ['documents' => $row['documents'], 'rows_exported' => $row['rows_exported'], 'citations' => $row['citations'], 'exported_on' => now()->toDateString()],
                );
            }
        });
    }

    /** @return array<int, array{source: string, year: int, category: string, documents: int, rows_exported: int, citations: int}> */
    private function summarize(string $source, int $year, string $path): array
    {
        $records = (new SpreadsheetReader)->read($path, 'xlsx', 'Sheet1', 'NO');
        $titleKey = $source === 'WOS' || $source === 'SCOPUS' ? 'title' : 'title';
        $categoryKey = self::CATEGORY_COLUMN[$source];

        // judul unik => [kategori, sitasi]
        $unique = [];
        $rowsExported = 0;
        foreach ($records['rows'] as $record) {
            $d = $record['data'];
            $title = trim((string) ($d[$titleKey] ?? ''));
            if ($title === '') {
                continue;
            }
            $rowsExported++;
            $key = TitleKey::normalize($title);
            $citations = is_numeric($d['citation'] ?? null) ? (int) $d['citation'] : 0;
            $category = trim((string) ($d[$categoryKey] ?? '')) ?: '-';
            $unique[$key] = [
                'category' => $unique[$key]['category'] ?? $category,
                'citations' => max($unique[$key]['citations'] ?? 0, $citations),
            ];
        }

        $byCategory = [];
        foreach ($unique as $item) {
            $byCategory[$item['category']]['documents'] = ($byCategory[$item['category']]['documents'] ?? 0) + 1;
            $byCategory[$item['category']]['citations'] = ($byCategory[$item['category']]['citations'] ?? 0) + $item['citations'];
        }
        ksort($byCategory);

        $result = [[
            'source' => $source, 'year' => $year, 'category' => 'ALL',
            'documents' => count($unique), 'rows_exported' => $rowsExported,
            'citations' => array_sum(array_column($unique, 'citations')),
        ]];
        foreach ($byCategory as $category => $totals) {
            $result[] = [
                'source' => $source, 'year' => $year, 'category' => (string) $category,
                'documents' => $totals['documents'], 'rows_exported' => $totals['documents'], 'citations' => $totals['citations'],
            ];
        }

        return $result;
    }
}
