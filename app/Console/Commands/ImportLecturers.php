<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\LecturerImportService;
use App\Support\ImportFileException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lentera:import-dosen
    {file : Path file ekspor dosen: Excel (.xlsx) ekspor SINTA atau export-lecturers.json}
    {--apply : Simpan perubahan; tanpa ini hanya menampilkan rencana}
    {--sertakan-tidak-masuk-daftar : Dari Excel, ikut impor sheet "Tidak Masuk Daftar" sebagai profil tersembunyi}
    {--link=* : Konfirmasi nama yang mirip, format SINTA_ID=ID_PENULIS}')]
#[Description('Impor atau perbarui dosen dari ekspor SINTA (aman diulang, NIDN diabaikan)')]
class ImportLecturers extends Command
{
    public function handle(LecturerImportService $importer): int
    {
        $links = [];
        foreach ((array) $this->option('link') as $link) {
            if (preg_match('/^([^=\s]+)=(\d+)$/', (string) $link, $match) !== 1) {
                $this->error("Format --link salah: \"{$link}\". Gunakan SINTA_ID=ID_PENULIS.");

                return self::FAILURE;
            }
            $links[$match[1]] = (int) $match[2];
        }

        try {
            $plan = $importer->plan((string) $this->argument('file'), $links, (bool) $this->option('sertakan-tidak-masuk-daftar'));
        } catch (ImportFileException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->report($plan);

        if (! $this->option('apply')) {
            $this->info('Tidak ada yang disimpan. Jalankan dengan --apply untuk menyimpan.');

            return self::SUCCESS;
        }

        $importer->apply($plan);
        $this->info('Impor selesai.');

        return self::SUCCESS;
    }

    /** @param  array{items: array<int, array<string, mixed>>, unmapped_programs: array<string, int>}  $plan */
    private function report(array $plan): void
    {
        $items = collect($plan['items']);
        $count = fn (string $action): int => $items->where('action', $action)->count();

        $public = $items->filter(fn (array $item): bool => in_array($item['action'], [LecturerImportService::UPDATE, LecturerImportService::LINK, LecturerImportService::CREATE], true) && $item['attributes']['is_public']);
        $this->table(['Hasil', 'Jumlah'], [
            ['Diperbarui (SINTA ID sudah ada)', $count(LecturerImportService::UPDATE)],
            ['Ditautkan ke penulis yang ada', $count(LecturerImportService::LINK)],
            ['Dosen baru', $count(LecturerImportService::CREATE)],
            ['Perlu diperiksa (nama mirip), dilewati', $count(LecturerImportService::REVIEW)],
            ['Bermasalah, dilewati', $count(LecturerImportService::CONFLICT)],
            ['Di antara yang disimpan: tampil publik', $public->count()],
        ]);

        $reviews = $items->where('action', LecturerImportService::REVIEW);
        if ($reviews->isNotEmpty()) {
            $this->warn('Nama mirip. Bila orangnya sama, jalankan ulang dengan --link=SINTA_ID=ID_PENULIS:');
            $this->table(['SINTA ID', 'Nama di SINTA', 'ID penulis', 'Nama di LENTERA', 'Kemiripan'], $reviews->map(fn (array $item): array => [
                $item['sinta_id'], $item['name'], $item['author']->id, $item['author']->name, $item['percent'].'%',
            ])->all());
        }

        $conflicts = $items->where('action', LecturerImportService::CONFLICT);
        if ($conflicts->isNotEmpty()) {
            $this->warn('Bermasalah:');
            $this->table(['SINTA ID', 'Nama di SINTA', 'Masalah'], $conflicts->map(fn (array $item): array => [
                $item['sinta_id'], $item['name'], $item['message'],
            ])->all());
        }

        if ($plan['unmapped_programs'] !== []) {
            $this->warn('Prodi tanpa padanan di data master (kolom prodi dosen dikosongkan):');
            $this->table(['Prodi di SINTA', 'Jumlah dosen'], collect($plan['unmapped_programs'])
                ->map(fn (int $total, string $name): array => [$name, $total])->values()->all());
        }
    }
}
