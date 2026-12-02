<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AuthorType;
use App\Models\LecturerProfile;
use App\Models\RoadmapTopic;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\Work;
use App\Repositories\WorkRepository;
use App\Services\AuthorResolver;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Karya CONTOH agar halaman katalog bisa dilihat. Judul dan abstrak fiktif, tautan unduh
 * mengarah ke example.com. Hanya untuk lokal; jangan dijalankan di staging/production.
 *
 * Dijalankan otomatis oleh `db:seed` di lingkungan local. Untuk database yang sudah terisi tanpa
 * menghapus apa pun:  php artisan db:seed --class=DemoWorkSeeder
 * Aman diulang: dilewati bila sudah ada karya.
 */
class DemoWorkSeeder extends Seeder
{
    /** @var array<int, array<string, mixed>> */
    private const WORKS = [
        ['by' => 'andi.wijaya@kampus.ac.id', 'title' => 'Rancang Bangun Sistem Panel Surya Skala Rumah Tangga', 'year' => 2026, 'type' => 'RESEARCH', 'sdg' => [7, 13], 'kw' => ['energi', 'surya', 'efisiensi'], 'prodi' => 'Teknik Elektro', 'dl' => 42, 'ago' => 3, 'topic' => true, 'co' => 'Rudi Hartono'],
        ['by' => 'andi.wijaya@kampus.ac.id', 'title' => 'Pemantauan Kualitas Air Sungai Berbasis Sensor Murah', 'year' => 2025, 'type' => 'RESEARCH', 'sdg' => [6, 13], 'kw' => ['air', 'sensor', 'lingkungan'], 'prodi' => 'Teknik Informatika', 'dl' => 18, 'ago' => 12],
        ['by' => 'farah.amelia@kampus.ac.id', 'title' => 'Adopsi Pembayaran Digital pada Usaha Mikro Kecil', 'year' => 2026, 'type' => 'RESEARCH', 'sdg' => [8, 9], 'kw' => ['pembayaran digital', 'umkm'], 'prodi' => 'Manajemen S1', 'dl' => 65, 'ago' => 5],
        ['by' => 'farah.amelia@kampus.ac.id', 'title' => 'Pelatihan Pembukuan Sederhana bagi Pedagang Pasar', 'year' => 2026, 'type' => 'PKM', 'sdg' => [8, 1], 'kw' => ['pembukuan', 'umkm', 'pelatihan'], 'prodi' => 'Akuntansi S1', 'dl' => 9, 'ago' => 1],
        ['by' => 'bayu.prasetyo@kampus.ac.id', 'title' => 'Pengelolaan Koleksi Digital Perpustakaan Perguruan Tinggi', 'year' => 2025, 'type' => 'RESEARCH', 'sdg' => [4, 9], 'kw' => ['perpustakaan', 'koleksi digital'], 'prodi' => 'Perpustakaan dan Sains Informasi', 'dl' => 31, 'ago' => 20],
        ['by' => 'nadia.putri@kampus.ac.id', 'title' => 'Penggunaan Media Interaktif untuk Meningkatkan Literasi Dasar', 'year' => 2026, 'type' => 'RESEARCH', 'sdg' => [4], 'kw' => ['literasi', 'media interaktif', 'pelatihan'], 'prodi' => 'Bahasa Inggris', 'dl' => 54, 'ago' => 8],
        ['by' => 'nadia.putri@kampus.ac.id', 'title' => 'Pendampingan Guru Sekolah Dasar dalam Pembelajaran Digital', 'year' => 2025, 'type' => 'PKM', 'sdg' => [4, 10], 'kw' => ['guru', 'pembelajaran digital', 'pelatihan'], 'prodi' => 'Bahasa Inggris', 'dl' => 14, 'ago' => 30],
        ['by' => 'lestari@kampus.ac.id', 'title' => 'Analisis Kinerja Keuangan Perusahaan Sektor Energi', 'year' => 2026, 'type' => 'RESEARCH', 'sdg' => [7, 8], 'kw' => ['kinerja keuangan', 'energi'], 'prodi' => 'Magister Manajemen', 'dl' => 23, 'ago' => 15, 'co' => 'Sinta Maharani'],
    ];

    public function run(WorkRepository $articles, AuthorResolver $resolver): void
    {
        if (Work::query()->exists()) {
            $this->command?->warn('Karya sudah ada; DemoWorkSeeder dilewati.');

            return;
        }

        $topicId = RoadmapTopic::query()->where('type', 'RESEARCH')->orderBy('id')->value('id');

        foreach (self::WORKS as $i => $work) {
            $admin = User::query()->where('role', 'ADMIN')->orderBy('id')->first();
            $dosen = collect(DemoSeeder::DOSEN)->firstWhere('email', $work['by']);
            $lead = $dosen === null ? null : LecturerProfile::query()->where('slug', Str::slug($dosen['name']))->first()?->author;
            $program = StudyProgram::query()->where('name', $work['prodi'])->first();
            if ($admin === null || $lead === null || $program === null) {
                continue; // DemoSeeder belum dijalankan
            }

            $authorList = [['author_id' => $lead->id, 'corresponding' => true]];
            if (isset($work['co'])) {
                $authorList[] = ['author_id' => $resolver->resolve($work['co'], AuthorType::Eksternal)->author->id];
            }

            $isPkm = $work['type'] === 'PKM';
            $article = $articles->create([
                'title' => $work['title'],
                'abstract' => "Ini adalah abstrak contoh untuk karya \"{$work['title']}\". Teks ini fiktif dan dibuat hanya untuk menguji tampilan halaman LENTERA, termasuk panjang paragraf dan pemenggalan baris.\n\nParagraf kedua menjelaskan metode, hasil, dan kesimpulan secara singkat sebagai contoh isi.",
                'year' => $work['year'],
                'type' => $work['type'],
                'created_by' => $admin->id,
                'source' => 'MANUAL',
                'study_program_id' => $program->id,
                'download_url' => 'https://example.com/karya-contoh-'.($i + 1),
                'region' => $isPkm ? 'REGIONAL' : null,
                'partner' => $isPkm ? 'Mitra Contoh' : null,
                'roadmap_topic_id' => ($work['topic'] ?? false) ? $topicId : null,
                'keywords' => $work['kw'],
                'sdg_numbers' => $work['sdg'],
                'authors' => $authorList,
            ]);

            Work::query()->whereKey($article->id)->update([
                'download_count' => $work['dl'],
                'published_at' => now()->subDays($work['ago']),
            ]);
        }

        $this->command?->info('Seed karya contoh selesai: '.Work::query()->count().' karya terbit.');
    }
}
