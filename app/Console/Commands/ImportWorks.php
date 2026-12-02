<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\WorkImportService;
use App\Support\ImportFileException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lentera:import-karya
    {file : Path file karya: export-works.json (SINTA) atau Excel "Data BUKU & HKI"}
    {--apply : Simpan perubahan; tanpa ini hanya menampilkan rencana}')]
#[Description('Impor atau perbarui karya dosen dari ekspor SINTA (JSON) atau Excel Buku & HKI (aman diulang)')]
class ImportWorks extends Command
{
    public function handle(WorkImportService $importer): int
    {
        try {
            $plan = $importer->plan((string) $this->argument('file'));
        } catch (ImportFileException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $items = collect($plan['items']);
        $count = fn (string $action): int => $items->where('action', $action)->count();

        $this->table(['Hasil', 'Jumlah'], [
            ['Karya baru', $count(WorkImportService::CREATE)],
            ['Diperbarui', $count(WorkImportService::UPDATE)],
            ['Dilekatkan ke karya yang sudah ada', $count(WorkImportService::LINK)],
            ['Dilewati', $count(WorkImportService::SKIP)],
            ['Disatukan dengan karya yang sudah ada (jenis, tahun, judul sama)', $plan['linked']],
            ['Sudah tersimpan tetapi tidak ada di file (tidak dihapus)', $plan['missing_from_file']],
            ['Karya tanpa dosen yang cocok (tetap masuk bila ada daftar penulis asli)', $plan['without_authors']],
        ]);

        if ($plan['fuzzy'] !== []) {
            $this->warn('Nama dosen yang disatukan karena mirip (tinjau; dicatat sebagai alias saat disimpan):');
            $this->table(['Penulisan di file', 'Disatukan ke'], collect($plan['fuzzy'])->map(fn (string $to, string $from): array => [$from, $to])->values()->all());
        }
        if ($plan['new_authors'] !== []) {
            $this->warn('Nama dosen yang belum ada di data dosen (dibuat sebagai dosen tanpa profil):');
            $this->table(['Nama', 'Jumlah karya'], collect($plan['new_authors'])->map(fn (int $total, string $name): array => [$name, $total])->values()->all());
        }
        if ($plan['ambiguous'] !== []) {
            $this->error('Nama cocok dengan lebih dari satu dosen (tidak ditautkan, periksa manual):');
            $this->table(['Nama', 'Jumlah karya'], collect($plan['ambiguous'])->map(fn (int $total, string $name): array => [$name, $total])->values()->all());
        }

        $skipped = $items->where('action', WorkImportService::SKIP);
        if ($skipped->isNotEmpty()) {
            $this->warn('Karya yang dilewati:');
            $this->table(['Kunci', 'Masalah'], $skipped->map(fn (array $item): array => [$item['key'], $item['message']])->all());
        }

        if (! $this->option('apply')) {
            $this->info('Tidak ada yang disimpan. Jalankan dengan --apply untuk menyimpan.');

            return self::SUCCESS;
        }

        $importer->apply($plan);
        $this->info('Impor selesai.');

        return self::SUCCESS;
    }
}
