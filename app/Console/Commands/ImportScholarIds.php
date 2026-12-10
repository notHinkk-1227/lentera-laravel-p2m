<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ScholarIdImportService;
use App\Support\ImportFileException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lentera:import-scholar
    {file : File CSV dengan kolom sinta_id dan gs_url_atau_id (ID profil Google Scholar atau URL-nya)}
    {--apply : Simpan perubahan; tanpa ini hanya menampilkan rencana}')]
#[Description('Impor ID profil Google Scholar dosen dari CSV, dicocokkan lewat ID SINTA (aman diulang)')]
class ImportScholarIds extends Command
{
    public function handle(ScholarIdImportService $importer): int
    {
        try {
            $plan = $importer->plan((string) $this->argument('file'));
        } catch (ImportFileException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $counts = array_count_values(array_column($plan, 'status'));
        $this->table(['Status', 'Jumlah'], collect($counts)->map(fn (int $total, string $status): array => [$status, $total])->values()->all());

        $problems = array_filter($plan, fn (array $row): bool => in_array($row['status'], [
            ScholarIdImportService::EMPTY, ScholarIdImportService::INVALID, ScholarIdImportService::UNKNOWN, ScholarIdImportService::CONFLICT,
        ], true));
        if ($problems !== []) {
            $this->warn('Baris yang dilewati:');
            $this->table(['Baris', 'ID SINTA', 'Nama', 'Status', 'Catatan'], array_map(fn (array $row): array => [
                $row['row'], $row['sinta_id'], $row['name'], $row['status'], $row['note'],
            ], array_values($problems)));
        }

        $changed = array_filter($plan, fn (array $row): bool => $row['status'] === ScholarIdImportService::CHANGED);
        if ($changed !== []) {
            $this->warn('ID Scholar yang akan DIGANTI (periksa sebelum menyimpan):');
            $this->table(['Baris', 'ID SINTA', 'Nama', 'ID baru', 'Catatan'], array_map(fn (array $row): array => [
                $row['row'], $row['sinta_id'], $row['name'], $row['scholar_id'], $row['note'],
            ], array_values($changed)));
        }

        if (! $this->option('apply')) {
            $this->info('Tidak ada yang disimpan. Jalankan dengan --apply untuk menyimpan.');

            return self::SUCCESS;
        }

        $this->info('Impor selesai: '.$importer->apply($plan).' dosen diperbarui.');

        return self::SUCCESS;
    }
}
