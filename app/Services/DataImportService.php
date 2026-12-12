<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ImportKind;
use App\Models\PublicationStat;
use App\Models\User;
use App\Support\ImportFileException;
use App\Support\ImportReport;

/**
 * Pintu tunggal impor massal dari halaman admin. Tiap jenis data memakai service impornya sendiri
 * (rencana dulu, simpan kemudian); di sini hasil rencana itu diubah menjadi ImportReport yang seragam
 * supaya pratinjau dan hasilnya bisa ditampilkan dengan cara yang sama. Mode pratinjau tidak
 * menyimpan apa pun; mode simpan menjalankan ulang rencana dari file yang sama.
 */
class DataImportService
{
    public function __construct(
        private readonly WorkExcelImportService $works,
        private readonly WorkImportService $booksAndHki,
        private readonly LecturerImportService $lecturers,
        private readonly PublicationStatsImportService $statistics,
        private readonly ScholarIdImportService $scholarIds,
        private readonly LecturerPhotoImportService $photos,
    ) {}

    /**
     * @param  string  $path  file yang diunggah; untuk statistik berupa folder berisi file ekspor
     * @param  array{include_excluded?: bool, links?: array<string, int>}  $options
     *
     * @throws ImportFileException bila file tidak bisa dibaca atau bentuknya tidak sesuai
     */
    public function run(ImportKind $kind, User $admin, string $path, string $extension, bool $dryRun, array $options = []): ImportReport
    {
        return match ($kind) {
            ImportKind::Karya => $this->works->run($admin, $path, $extension, $dryRun),
            ImportKind::BukuHki => $this->runBooksAndHki($path, $dryRun),
            ImportKind::Dosen => $this->runLecturers($path, $dryRun, $options),
            ImportKind::Statistik => $this->runStatistics($path, $dryRun),
            ImportKind::Scholar => $this->runScholarIds($path, $dryRun),
            ImportKind::Foto => $this->runPhotos($path, $dryRun),
        };
    }

    private function runPhotos(string $zipPath, bool $dryRun): ImportReport
    {
        $plan = $this->photos->plan($zipPath);
        $report = new ImportReport;

        foreach ($plan as $row) {
            $title = ($row['name'] !== '' ? $row['name'].' (SINTA '.$row['sinta_id'].')' : $row['file']);
            match ($row['status']) {
                LecturerPhotoImportService::NEW => $report->add($row['row'], $title, ImportReport::OK, ['Foto baru dari '.$row['file'].'.']),
                LecturerPhotoImportService::REPLACE => $report->add($row['row'], $title, ImportReport::OK, ['Menggantikan foto yang sudah ada, dari '.$row['file'].'.']),
                default => $report->add($row['row'], $title, ImportReport::ERROR, [$row['file'].': '.$row['note']]),
            };
        }
        $report->addNote('info', 'Saat disimpan, setiap foto dipotong menjadi persegi 400×400 dengan wajah di tengah.');

        if (! $dryRun) {
            $this->photos->apply($zipPath, $plan);
        }

        return $report;
    }

    private function runBooksAndHki(string $path, bool $dryRun): ImportReport
    {
        $plan = $this->booksAndHki->plan($path);
        $report = new ImportReport;

        foreach ($plan['items'] as $index => $item) {
            [$status, $messages] = match ($item['action']) {
                WorkImportService::CREATE => [ImportReport::OK, ['Karya baru ('.($item['attributes']['type'] ?? '-').').']],
                WorkImportService::UPDATE => [ImportReport::OK, ['Karya dengan kunci yang sama sudah ada, datanya diperbarui.']],
                WorkImportService::LINK => [ImportReport::OK, ['Disatukan dengan karya yang sudah ada (jenis, tahun, dan judul sama).']],
                default => [ImportReport::ERROR, [(string) ($item['message'] ?? 'Dilewati.')]],
            };
            $report->add($index + 1, (string) $item['title'], $status, $messages);
        }

        if ($plan['fuzzy'] !== []) {
            $report->addNote('warning', 'Nama dosen disatukan karena mirip (dicatat sebagai alias saat disimpan). Tinjau bila perlu:', collect($plan['fuzzy'])
                ->map(fn (string $to, string $from): string => "{$from} → {$to}")->values()->all());
        }
        if ($plan['new_authors'] !== []) {
            $report->addNote('warning', 'Nama berikut belum ada di data dosen dan akan dibuat sebagai dosen tanpa profil:', collect($plan['new_authors'])
                ->map(fn (int $total, string $name): string => "{$name} ({$total} karya)")->values()->all());
        }
        if ($plan['ambiguous'] !== []) {
            $report->addNote('danger', 'Nama cocok dengan lebih dari satu dosen, tidak ditautkan. Periksa manual:', collect($plan['ambiguous'])
                ->map(fn (int $total, string $name): string => "{$name} ({$total} karya)")->values()->all());
        }
        if ($plan['missing_from_file'] > 0) {
            $report->addNote('info', $plan['missing_from_file'].' karya sudah tersimpan tetapi tidak ada di file ini. Karya itu tidak dihapus.');
        }

        if (! $dryRun) {
            $this->booksAndHki->apply($plan);
        }

        return $report;
    }

    /**
     * @param  array{include_excluded?: bool, links?: array<string, int>}  $options
     */
    private function runLecturers(string $path, bool $dryRun, array $options): ImportReport
    {
        $plan = $this->lecturers->plan($path, $options['links'] ?? [], (bool) ($options['include_excluded'] ?? false));
        $report = new ImportReport;

        foreach ($plan['items'] as $index => $item) {
            $title = $item['name'].' (SINTA '.($item['sinta_id'] !== '' ? $item['sinta_id'] : '-').')';
            $visibility = ($item['attributes']['is_public'] ?? false) ? 'Tampil publik di MAESTRO.' : 'Profil tersembunyi.';

            match ($item['action']) {
                LecturerImportService::UPDATE => $report->add($index + 1, $title, ImportReport::OK, ['Profil yang sudah ada diperbarui dari SINTA.']),
                LecturerImportService::LINK => $report->add($index + 1, $title, ImportReport::OK, ['Ditautkan ke penulis yang sudah ada: '.$item['author']->name.' (ID '.$item['author']->id.').', $visibility]),
                LecturerImportService::CREATE => $report->add($index + 1, $title, ImportReport::OK, ['Dosen baru. '.$visibility]),
                LecturerImportService::REVIEW => $report->add($index + 1, $title, ImportReport::REVIEW, [
                    'Namanya mirip '.$item['author']->name.' (ID '.$item['author']->id.', kemiripan '.$item['percent'].'%). Belum disimpan, kecuali Anda mencentang tautan.',
                ], [
                    'key' => $item['sinta_id'],
                    'author_id' => (int) $item['author']->id,
                    'label' => 'Orangnya sama dengan '.$item['author']->name.' (ID '.$item['author']->id.')',
                ]),
                default => $report->add($index + 1, $title, ImportReport::ERROR, [(string) ($item['message'] ?? 'Bermasalah, dilewati.')]),
            };
        }

        if ($plan['unmapped_programs'] !== []) {
            $report->addNote('warning', 'Prodi berikut tidak punya padanan di data master, jadi prodi dosennya dikosongkan:', collect($plan['unmapped_programs'])
                ->map(fn (int $total, string $name): string => "{$name} ({$total} dosen)")->values()->all());
        }
        $report->addNote('info', 'NIDN, NUPTK, dan NRK di file tidak dibaca dan tidak disimpan.');

        if (! $dryRun) {
            $this->lecturers->apply($plan);
        }

        return $report;
    }

    private function runStatistics(string $folder, bool $dryRun): ImportReport
    {
        $plan = $this->statistics->plan($folder);
        $existing = PublicationStat::query()->get()->keyBy(fn (PublicationStat $stat): string => $stat->source.'|'.$stat->year.'|'.$stat->category);
        $report = new ImportReport;

        foreach (collect($plan)->where('category', 'ALL')->values() as $index => $row) {
            $before = $existing->get($row['source'].'|'.$row['year'].'|ALL');
            $categories = collect($plan)->where('source', $row['source'])->where('year', $row['year'])->where('category', '!=', 'ALL')->count();
            $messages = [
                "{$row['documents']} karya (judul unik) dari {$row['rows_exported']} baris, {$row['citations']} sitasi, {$categories} kategori.",
                $before === null ? 'Data baru.' : "Menggantikan angka sebelumnya: {$before->documents} karya, {$before->citations} sitasi.",
            ];
            $report->add($index + 1, (PublicationStat::SOURCES[$row['source']] ?? $row['source']).' '.$row['year'], ImportReport::OK, $messages);
        }

        if (! $dryRun) {
            $this->statistics->apply($plan);
        }

        return $report;
    }

    private function runScholarIds(string $path, bool $dryRun): ImportReport
    {
        $plan = $this->scholarIds->plan($path);
        $report = new ImportReport;

        foreach ($plan as $row) {
            $title = trim(($row['name'] !== '' ? $row['name'] : '(tanpa nama)').' (SINTA '.$row['sinta_id'].')');
            match ($row['status']) {
                ScholarIdImportService::NEW => $report->add($row['row'], $title, ImportReport::OK, ['ID Scholar baru: '.$row['scholar_id'].'.']),
                ScholarIdImportService::CHANGED => $report->add($row['row'], $title, ImportReport::OK, ['ID Scholar akan DIGANTI menjadi '.$row['scholar_id'].'. '.$row['note']]),
                ScholarIdImportService::SAME => $report->add($row['row'], $title, ImportReport::SKIPPED, ['Sama dengan yang sudah tersimpan.']),
                ScholarIdImportService::EMPTY => $report->add($row['row'], $title, ImportReport::SKIPPED, ['Kolom ID/URL Scholar kosong.']),
                default => $report->add($row['row'], $title, ImportReport::ERROR, [$row['status'].': '.$row['note']]),
            };
        }

        if (! $dryRun) {
            $this->scholarIds->apply($plan);
        }

        return $report;
    }
}
