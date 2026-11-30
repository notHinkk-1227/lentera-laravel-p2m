<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Author;
use App\Models\AuthorAlias;
use App\Models\Work;
use App\Repositories\AuthorRepository;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('lentera:audit-data
    {--perbaiki : Gabungkan otomatis penulis DOSEN tanpa profil yang punya kandidat dosen tunggal}')]
#[Description('Periksa kualitas data: penulis ganda, dosen tanpa profil, karya tanpa penulis, alias otomatis')]
class AuditData extends Command
{
    public function handle(): int
    {
        $problems = 0;

        // Karya tanpa dosen terdata tetapi dengan daftar penulis asli (authors_text) wajar, mis. buku yang
        // penulisnya dosen luar; yang dilaporkan hanya karya tanpa informasi penulis sama sekali.
        $problems += $this->section('Karya tanpa penulis sama sekali', Work::query()->whereDoesntHave('authors')->whereNull('authors_text')->get(['id', 'type', 'year', 'title'])
            ->map(fn (Work $w): array => [$w->id, $w->type->value, $w->year, mb_substr($w->title, 0, 70)])->all(), ['ID', 'Jenis', 'Tahun', 'Judul']);

        $problems += $this->section('Karya publik tanpa prodi (jenis penelitian/PkM seharusnya punya prodi)', Work::query()
            ->whereIn('type', ['RESEARCH', 'PKM'])->whereNull('study_program_id')->get(['id', 'type', 'year', 'title'])
            ->map(fn (Work $w): array => [$w->id, $w->type->value, $w->year, mb_substr($w->title, 0, 70)])->all(), ['ID', 'Jenis', 'Tahun', 'Judul']);

        // Penulis bertipe DOSEN tanpa profil dosen: hantu dari impor yang tidak tersambung ke halaman dosen.
        $ghosts = Author::query()->where('type', 'DOSEN')->whereDoesntHave('lecturerProfile')->withCount('works')->orderBy('name')->get();
        $lecturers = Author::query()->whereHas('lecturerProfile')->get(['id', 'name', 'name_key']);
        $rows = [];
        $merged = 0;
        foreach ($ghosts as $ghost) {
            $near = $lecturers->filter(fn (Author $l): bool => $this->near($ghost->name_key, $l->name_key));
            if ($this->option('perbaiki') && $near->count() === 1) {
                app(AuthorRepository::class)->merge($ghost, $near->first());
                $merged++;

                continue;
            }
            $rows[] = [$ghost->id, $ghost->name, $ghost->works_count, $near->pluck('name')->take(3)->implode('; ') ?: '-'];
        }
        $problems += $this->section('Penulis bertipe DOSEN yang belum punya profil dosen (tidak muncul di halaman dosen)', $rows, ['ID', 'Nama', 'Karya', 'Dosen yang mirip']);
        if ($merged > 0) {
            $this->info("{$merged} penulis digabung ke dosen yang cocok.");
        }

        // Nama yang sama (tanpa gelar) dengan tipe sama lebih dari satu baris.
        $dups = DB::table('authors')->selectRaw('name_key, type, COUNT(*) AS total')->groupBy('name_key', 'type')->havingRaw('COUNT(*) > 1')->get();
        $problems += $this->section('Nama penulis kembar (gabungkan dengan lentera:gabung-penulis)', $dups->map(fn ($d): array => [$d->name_key, $d->type, $d->total])->all(), ['Nama (dinormalkan)', 'Tipe', 'Jumlah']);

        $auto = AuthorAlias::query()->where('origin', 'AUTO')->with('author')->get();
        $this->section('Alias yang ditebak otomatis (tinjau; bukan masalah)', $auto->map(fn (AuthorAlias $a): array => [$a->alias, $a->author->name])->all(), ['Penulisan', 'Disatukan ke']);

        $textOnly = Work::query()->whereDoesntHave('authors')->whereNotNull('authors_text')->count();
        $this->line("Karya yang hanya punya daftar penulis asli (tanpa dosen terdata): {$textOnly}.");

        $public = DB::table('lecturer_profiles')->where('is_public', true)->count();
        $noWorks = DB::table('lecturer_profiles')->where('is_public', true)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('work_authors')->whereColumn('work_authors.author_id', 'lecturer_profiles.author_id'))->count();
        $this->line("Dosen publik: {$public}, di antaranya tanpa satu pun karya: {$noWorks}.");

        $this->line($problems === 0 ? 'Tidak ada masalah data.' : "Total {$problems} temuan yang perlu ditinjau.");

        return self::SUCCESS;
    }

    /** @param  array<int, array<int, mixed>>  $rows */
    private function section(string $title, array $rows, array $headers): int
    {
        if ($rows === []) {
            return 0;
        }
        $this->warn($title.' ('.count($rows).')');
        $this->table($headers, array_slice($rows, 0, 50));
        if (count($rows) > 50) {
            $this->line('… dan '.(count($rows) - 50).' lainnya.');
        }

        return count($rows);
    }

    private function near(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }
        $ta = explode(' ', $a);
        $tb = explode(' ', $b);
        sort($ta);
        sort($tb);
        if ($ta === $tb) {
            return true;
        }
        similar_text($a, $b, $percent);

        return $percent >= 92;
    }
}
