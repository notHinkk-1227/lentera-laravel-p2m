<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PublicationStatsImportService;
use App\Support\ImportFileException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lentera:import-statistik
    {folder : Folder berisi file ekspor publikasi, mis. export_scopus_publication_2025_Universitas_Widyatama.xlsx (boleh berlapis)}
    {--apply : Simpan perubahan; tanpa ini hanya menampilkan rencana}')]
#[Description('Impor angka publikasi universitas per sumber dan tahun dari ekspor SINTA (aman diulang)')]
class ImportPublicationStats extends Command
{
    public function handle(PublicationStatsImportService $importer): int
    {
        try {
            $plan = $importer->plan((string) $this->argument('folder'));
        } catch (ImportFileException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $totals = collect($plan)->where('category', 'ALL');
        $this->table(['Sumber', 'Tahun', 'Karya (judul unik)', 'Baris di file', 'Sitasi'], $totals->map(fn (array $row): array => [
            $row['source'], $row['year'], $row['documents'], $row['rows_exported'], $row['citations'],
        ])->values()->all());

        if (! $this->option('apply')) {
            $this->info('Tidak ada yang disimpan. Jalankan dengan --apply untuk menyimpan.');

            return self::SUCCESS;
        }

        $importer->apply($plan);
        $this->info('Impor selesai.');

        return self::SUCCESS;
    }
}
