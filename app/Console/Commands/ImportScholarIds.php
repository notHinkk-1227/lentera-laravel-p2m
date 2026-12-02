<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LecturerProfile;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lentera:import-scholar
    {file : Path file CSV berisi kolom sinta_id dan gs_url_atau_id (URL profil Scholar atau ID-nya)}
    {--apply : Simpan perubahan; tanpa ini hanya menampilkan rencana}')]
#[Description('Isi ID Google Scholar dosen (lecturer_profiles.scholar_id) dari CSV (aman diulang)')]
class ImportScholarIds extends Command
{
    public function handle(): int
    {
        $path = (string) $this->argument('file');
        if (! is_file($path)) {
            $this->error("File tidak ditemukan: {$path}");

            return self::FAILURE;
        }

        $handle = fopen($path, 'r');
        $firstLine = (string) fgets($handle);
        rewind($handle);
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $header = array_map(fn ($c) => trim(ltrim((string) $c, "\xEF\xBB\xBF")), (array) fgetcsv($handle, 0, $delimiter));
        if (! in_array('sinta_id', $header, true) || ! in_array('gs_url_atau_id', $header, true)) {
            fclose($handle);
            $this->error('Kolom sinta_id dan gs_url_atau_id harus ada di baris pertama CSV.');

            return self::FAILURE;
        }

        $filled = $updated = $unchanged = $bad = $missing = 0;
        $line = 1;

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            $line++;
            if (count($row) !== count($header)) {
                $bad++;
                $this->warn("Baris #{$line} dilewati: jumlah kolom tidak sama dengan header.");

                continue;
            }
            $data = array_combine($header, $row);
            $raw = trim((string) $data['gs_url_atau_id']);
            if ($raw === '') {
                continue;
            }
            $filled++;

            if (preg_match('/[?&]user=([A-Za-z0-9_-]{12})/', $raw, $m) === 1) {
                $scholarId = $m[1];
            } elseif (preg_match('/^[A-Za-z0-9_-]{12}$/', $raw) === 1) {
                $scholarId = $raw;
            } else {
                $bad++;
                $this->warn("Baris #{$line} ({$data['name']}): format tidak dikenali -> {$raw}");

                continue;
            }

            $profile = LecturerProfile::query()->where('sinta_id', trim((string) $data['sinta_id']))->first();
            if ($profile === null) {
                $missing++;
                $this->warn("sinta_id {$data['sinta_id']} ({$data['name']}) belum ada di database. Impor dosen dulu.");

                continue;
            }

            if ($profile->scholar_id === $scholarId) {
                $unchanged++;

                continue;
            }

            $updated++;
            if ($this->option('apply')) {
                $profile->scholar_id = $scholarId;
                $profile->save();
            }
        }
        fclose($handle);

        $this->table(['Terisi di CSV', 'Akan/telah diubah', 'Sudah sama', 'Format salah', 'Dosen tidak ditemukan'], [[$filled, $updated, $unchanged, $bad, $missing]]);

        if (! $this->option('apply')) {
            $this->info('Tidak ada yang disimpan. Jalankan dengan --apply untuk menyimpan.');
        } else {
            $this->info('Selesai.');
        }

        return self::SUCCESS;
    }
}
