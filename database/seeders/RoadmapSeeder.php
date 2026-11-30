<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\WorkType;
use App\Models\PkmFocusArea;
use App\Models\ResearchStream;
use App\Models\ResearchTheme;
use App\Models\RoadmapTopic;
use App\Models\RoadmapYear;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Taksonomi roadmap Renstra 2024-2028. Aman dijalankan berulang (updateOrCreate).
 * Hasil akhir harus: 72 topik (50 riset + 22 PkM), 10 tema, 4 spesialisasi, 6 bidang PkM, 5 tahun.
 * Data dikonversi otomatis dari prisma/roadmap.ts.
 */
class RoadmapSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach ($this->themes() as $theme) {
                ResearchTheme::updateOrCreate(['slug' => $theme['slug']], ['name' => $theme['name']]);
            }

            $streamIds = [];
            foreach ($this->streams() as $stream) {
                $row = ResearchStream::updateOrCreate(['slug' => $stream['slug']], ['name' => $stream['name']]);
                $row->themes()->sync(ResearchTheme::whereIn('slug', $stream['themes'])->pluck('id')->all());
                $streamIds[$stream['slug']] = $row->id;
            }

            foreach ($this->pkmFocusAreas() as $area) {
                PkmFocusArea::updateOrCreate(['slug' => $area['slug']], ['name' => $area['name']]);
            }

            foreach ($this->years() as $year) {
                RoadmapYear::updateOrCreate(['year' => $year['year']], ['pkm_theme' => $year['pkm_theme']]);
            }

            foreach ($this->researchTopics() as $group) {
                foreach ($group['topics'] as $topic) {
                    $slug = sprintf('research-%s-%d-%s', $group['stream'], $topic['year'], strtolower($topic['code']));
                    RoadmapTopic::updateOrCreate(['slug' => $slug], [
                        'type' => WorkType::Research->value,
                        'year' => $topic['year'],
                        'code' => $topic['code'],
                        'title' => $topic['title'],
                        'research_stream_id' => $streamIds[$group['stream']],
                    ]);
                }
            }

            foreach ($this->pkmTopics() as $topic) {
                $slug = sprintf('pkm-%d-%s', $topic['year'], strtolower($topic['code']));
                RoadmapTopic::updateOrCreate(['slug' => $slug], [
                    'type' => WorkType::Pkm->value,
                    'year' => $topic['year'],
                    'code' => $topic['code'],
                    'title' => $topic['title'],
                    'research_stream_id' => null,
                ]);
            }
        });

        $this->command?->info(sprintf(
            'Seed roadmap selesai: %d topik (harusnya 72), %d tema (10), %d spesialisasi (4), %d bidang PkM (6).',
            RoadmapTopic::count(), ResearchTheme::count(), ResearchStream::count(), PkmFocusArea::count(),
        ));
    }

    /** @return array<int, array{slug:string, name:string}> */
    private function themes(): array
    {
        return [
            [
                'slug' => 'humaniora',
                'name' => 'Humaniora',
            ],
            [
                'slug' => 'budaya-dan-informasi',
                'name' => 'Budaya dan Informasi',
            ],
            [
                'slug' => 'lingkungan-hidup',
                'name' => 'Lingkungan Hidup',
            ],
            [
                'slug' => 'pangan',
                'name' => 'Pangan',
            ],
            [
                'slug' => 'energi',
                'name' => 'Energi',
            ],
            [
                'slug' => 'transportasi',
                'name' => 'Transportasi',
            ],
            [
                'slug' => 'rekayasa-keteknikan',
                'name' => 'Rekayasa Keteknikan',
            ],
            [
                'slug' => 'manajemen',
                'name' => 'Manajemen',
            ],
            [
                'slug' => 'tata-kelola-keuangan',
                'name' => 'Tata Kelola Keuangan',
            ],
            [
                'slug' => 'inovasi-berkelanjutan',
                'name' => 'Inovasi Berkelanjutan',
            ],
        ];
    }

    /** @return array<int, array{slug:string, name:string, themes:array<int,string>}> */
    private function streams(): array
    {
        return [
            [
                'slug' => 'sustainability',
                'name' => 'Sustainability',
                'themes' => ['lingkungan-hidup', 'energi', 'inovasi-berkelanjutan', 'transportasi', 'pangan'],
            ],
            [
                'slug' => 'inovasi-teknologi',
                'name' => 'Inovasi Teknologi',
                'themes' => ['rekayasa-keteknikan', 'tata-kelola-keuangan', 'energi', 'transportasi', 'manajemen'],
            ],
            [
                'slug' => 'rich-content-and-value',
                'name' => 'Rich Content and Value',
                'themes' => ['humaniora', 'budaya-dan-informasi', 'pangan', 'manajemen'],
            ],
            [
                'slug' => 'kolaborasi-dan-kreativitas',
                'name' => 'Kolaborasi dan Kreativitas',
                'themes' => ['humaniora', 'budaya-dan-informasi', 'manajemen', 'transportasi'],
            ],
        ];
    }

    /** @return array<int, array{slug:string, name:string}> */
    private function pkmFocusAreas(): array
    {
        return [
            [
                'slug' => 'pemberdayaan-masyarakat-desa-binaan',
                'name' => 'Pemberdayaan Masyarakat dan Desa Binaan',
            ],
            [
                'slug' => 'teknologi-tepat-guna-inovasi-digital',
                'name' => 'Teknologi Tepat Guna dan Inovasi Digital',
            ],
            [
                'slug' => 'ekonomi-kreatif-kewirausahaan',
                'name' => 'Pengembangan Ekonomi Kreatif dan Kewirausahaan',
            ],
            [
                'slug' => 'pendidikan-literasi-digital',
                'name' => 'Pendidikan, Literasi Digital, dan Kecakapan Hidup',
            ],
            [
                'slug' => 'lingkungan-hidup-green-campus',
                'name' => 'Lingkungan Hidup dan Green Campus',
            ],
            [
                'slug' => 'kolaborasi-internasional-pkm-global',
                'name' => 'Kolaborasi Internasional dan Program PkM Global',
            ],
        ];
    }

    /** @return array<int, array{year:int, pkm_theme:string}> */
    private function years(): array
    {
        return [
            [
                'year' => 2024,
                'pkm_theme' => 'Literasi Digital, Keberlanjutan UMKM, dan Kewirausahaan Inklusif',
            ],
            [
                'year' => 2025,
                'pkm_theme' => 'Tata Kelola Organisasi & Komunitas Berbasis Teknologi',
            ],
            [
                'year' => 2026,
                'pkm_theme' => 'Implementasi ESG (Environment, Social, Governance) di Masyarakat',
            ],
            [
                'year' => 2027,
                'pkm_theme' => 'Kolaborasi Komunitas & Pelestarian Budaya Digital',
            ],
            [
                'year' => 2028,
                'pkm_theme' => 'Evaluasi Dampak Ekonomi & Sosial Berbasis Teknologi AI',
            ],
        ];
    }

    /** @return array<int, array{stream:string, topics:array<int, array{year:int, code:string, title:string}>}> */
    private function researchTopics(): array
    {
        return [
            [
                'stream' => 'sustainability',
                'topics' => [
                    [
                        'year' => 2024,
                        'code' => 'A',
                        'title' => 'Strategi Bisnis Berkelanjutan',
                    ],
                    [
                        'year' => 2024,
                        'code' => 'B',
                        'title' => 'Pengelolaan Keuangan Berbasis Teknologi',
                    ],
                    [
                        'year' => 2024,
                        'code' => 'C',
                        'title' => 'Keberlanjutan Organisasi dengan Teknologi AI',
                    ],
                    [
                        'year' => 2024,
                        'code' => 'D',
                        'title' => 'Kewirausahaan',
                    ],
                    [
                        'year' => 2024,
                        'code' => 'E',
                        'title' => 'UMKM',
                    ],
                    [
                        'year' => 2025,
                        'code' => 'A',
                        'title' => 'Mitigasi Perubahan Iklim, Distribusi Media Digital',
                    ],
                    [
                        'year' => 2025,
                        'code' => 'B',
                        'title' => 'Mitigasi Risiko Keuangan Berbasis Teknologi',
                    ],
                    [
                        'year' => 2025,
                        'code' => 'C',
                        'title' => 'Blockchain untuk Tata Kelola Perusahaan, Rekrutmen Berbasis Teknologi AI',
                    ],
                    [
                        'year' => 2026,
                        'code' => 'A',
                        'title' => 'ESG dalam Bisnis, E-learning Berbasis Budaya',
                    ],
                    [
                        'year' => 2026,
                        'code' => 'B',
                        'title' => 'ESG dalam Bisnis, Terkait dengan Keuangan',
                    ],
                    [
                        'year' => 2026,
                        'code' => 'C',
                        'title' => 'Evaluasi ESG dalam Manajemen, Manajemen Kinerja Berbasis Data',
                    ],
                    [
                        'year' => 2027,
                        'code' => 'A',
                        'title' => 'ESG Berbasis Teknologi',
                    ],
                    [
                        'year' => 2027,
                        'code' => 'B',
                        'title' => 'Strategi Inovasi Organisasi Berbasis AI, Pengelolaan Perubahan Digital',
                    ],
                    [
                        'year' => 2028,
                        'code' => 'A',
                        'title' => 'Evaluasi Dampak Ekonomi dari Inovasi Berbasis Teknologi',
                    ],
                    [
                        'year' => 2028,
                        'code' => 'B',
                        'title' => 'Teknologi Manajemen Perubahan Berbasis AI',
                    ],
                ],
            ],
            [
                'stream' => 'inovasi-teknologi',
                'topics' => [
                    [
                        'year' => 2024,
                        'code' => 'A',
                        'title' => 'Energi Terbarukan, Game Inklusif',
                    ],
                    [
                        'year' => 2024,
                        'code' => 'B',
                        'title' => 'Implementasi Blockchain untuk Akuntansi Publik',
                    ],
                    [
                        'year' => 2024,
                        'code' => 'C',
                        'title' => 'Tata Kelola Berbasis Blockchain, Manajemen Risiko Berbasis Data',
                    ],
                    [
                        'year' => 2025,
                        'code' => 'A',
                        'title' => 'Blockchain untuk Keuangan, Fintech',
                    ],
                    [
                        'year' => 2025,
                        'code' => 'B',
                        'title' => 'Transparansi Keuangan Berbasis AI, Sistem Manajemen Keuangan Digital',
                    ],
                    [
                        'year' => 2025,
                        'code' => 'C',
                        'title' => 'Sistem Pelaporan Keuangan Berbasis AI, Pengelolaan Keberlanjutan Organisasi',
                    ],
                    [
                        'year' => 2026,
                        'code' => 'A',
                        'title' => 'Mobile Banking, Teknologi Perpustakaan Inklusif',
                    ],
                    [
                        'year' => 2026,
                        'code' => 'B',
                        'title' => 'Mobile Banking untuk Akuntansi Mikro, Akuntansi Keberlanjutan',
                    ],
                    [
                        'year' => 2026,
                        'code' => 'C',
                        'title' => 'Strategi Tata Kelola Perusahaan Berbasis ESG',
                    ],
                    [
                        'year' => 2027,
                        'code' => 'A',
                        'title' => 'AI untuk Risiko Keuangan, Platform Edukasi Berbasis Komunitas',
                    ],
                    [
                        'year' => 2027,
                        'code' => 'B',
                        'title' => 'Sistem Akuntansi Berbasis Komunitas',
                    ],
                    [
                        'year' => 2027,
                        'code' => 'C',
                        'title' => 'Pengembangan Platform CSR Berbasis Teknologi',
                    ],
                    [
                        'year' => 2028,
                        'code' => 'A',
                        'title' => 'AI untuk Risiko Keuangan, Platform Edukasi Berbasis Komunitas',
                    ],
                    [
                        'year' => 2028,
                        'code' => 'B',
                        'title' => 'Evaluasi Dampak Sistem Pembayaran Digital',
                    ],
                    [
                        'year' => 2028,
                        'code' => 'C',
                        'title' => 'Evaluasi Teknologi Pelaporan Keberlanjutan',
                    ],
                ],
            ],
            [
                'stream' => 'rich-content-and-value',
                'topics' => [
                    [
                        'year' => 2024,
                        'code' => 'A',
                        'title' => 'Energi Terbarukan, Digitalisasi Budaya Lokal, Eksplorasi Elemen Visual',
                    ],
                    [
                        'year' => 2024,
                        'code' => 'B',
                        'title' => 'Desain Konten Edukasi Visual yang Inklusif',
                    ],
                    [
                        'year' => 2025,
                        'code' => 'A',
                        'title' => 'AR untuk Budaya, Desain Visual Branding',
                    ],
                    [
                        'year' => 2025,
                        'code' => 'B',
                        'title' => 'Desain Konten Interaktif, Perpustakaan Digital',
                    ],
                    [
                        'year' => 2026,
                        'code' => 'A',
                        'title' => 'Blockchain untuk Data Budaya, Transformasi Seni Visual',
                    ],
                    [
                        'year' => 2026,
                        'code' => 'B',
                        'title' => 'Evaluasi Ilustrasi untuk Edukasi, Media Sosial',
                    ],
                    [
                        'year' => 2027,
                        'code' => 'A',
                        'title' => 'AI untuk Analisis Data Budaya, Pelestarian Warisan Budaya',
                    ],
                    [
                        'year' => 2027,
                        'code' => 'B',
                        'title' => 'Evaluasi Layanan Perpustakaan, Platform Edukasi Lokal',
                    ],
                    [
                        'year' => 2028,
                        'code' => 'A',
                        'title' => 'AI untuk Analisis Data Budaya, Pelestarian Warisan Budaya',
                    ],
                    [
                        'year' => 2028,
                        'code' => 'B',
                        'title' => 'Evaluasi Layanan Perpustakaan, Platform Edukasi Lokal',
                    ],
                ],
            ],
            [
                'stream' => 'kolaborasi-dan-kreativitas',
                'topics' => [
                    [
                        'year' => 2024,
                        'code' => 'A',
                        'title' => 'Produksi Film Budaya, Narasi untuk Disabilitas',
                    ],
                    [
                        'year' => 2024,
                        'code' => 'B',
                        'title' => 'Digitalisasi HR, CSR Digital, Literasi Teknologi dalam Bisnis',
                    ],
                    [
                        'year' => 2025,
                        'code' => 'A',
                        'title' => 'Pelatihan Komunitas Kreatif',
                    ],
                    [
                        'year' => 2025,
                        'code' => 'B',
                        'title' => 'Digitalisasi HR, CSR Digital, Literasi Teknologi dalam Bisnis',
                    ],
                    [
                        'year' => 2026,
                        'code' => 'A',
                        'title' => 'Penggunaan Data Digital untuk Komunitas Budaya',
                    ],
                    [
                        'year' => 2026,
                        'code' => 'B',
                        'title' => 'Integrasi Teknologi Digital untuk Mendukung Inovasi dan Adaptasi Perubahan dalam Manajemen',
                    ],
                    [
                        'year' => 2027,
                        'code' => 'A',
                        'title' => 'Kolaborasi Seniman dengan Teknologi',
                    ],
                    [
                        'year' => 2027,
                        'code' => 'B',
                        'title' => 'Integrasi Teknologi Digital untuk Mendukung Inovasi dan Adaptasi Perubahan dalam Manajemen',
                    ],
                    [
                        'year' => 2028,
                        'code' => 'A',
                        'title' => 'Kolaborasi Seniman dengan Teknologi',
                    ],
                    [
                        'year' => 2028,
                        'code' => 'B',
                        'title' => 'Integrasi Teknologi Digital untuk Mendukung Inovasi dan Adaptasi Perubahan dalam Manajemen',
                    ],
                ],
            ],
        ];
    }

    /** @return array<int, array{year:int, code:string, title:string}> */
    private function pkmTopics(): array
    {
        return [
            [
                'year' => 2024,
                'code' => 'A',
                'title' => 'Pelatihan Literasi Digital untuk UMKM',
            ],
            [
                'year' => 2024,
                'code' => 'B',
                'title' => 'Pendampingan Pengelolaan Keuangan Digital Berbasis Aplikasi Sederhana',
            ],
            [
                'year' => 2024,
                'code' => 'C',
                'title' => 'Edukasi Energi Terbarukan untuk Masyarakat Desa',
            ],
            [
                'year' => 2024,
                'code' => 'D',
                'title' => 'Produksi Konten Budaya Lokal untuk Edukasi Masyarakat',
            ],
            [
                'year' => 2025,
                'code' => 'A',
                'title' => 'Pelatihan Komunitas Kreatif: Branding Digital, AR/VR Sederhana untuk Budaya Lokal',
            ],
            [
                'year' => 2025,
                'code' => 'B',
                'title' => 'Workshop Mitigasi Risiko Keuangan Berbasis Teknologi AI bagi Koperasi/UMKM',
            ],
            [
                'year' => 2025,
                'code' => 'C',
                'title' => 'Literasi Blockchain untuk Tata Kelola Usaha Kecil & Organisasi Sosial',
            ],
            [
                'year' => 2025,
                'code' => 'D',
                'title' => 'Desain Konten Interaktif Perpustakaan Digital Desa',
            ],
            [
                'year' => 2026,
                'code' => 'A',
                'title' => 'Edukasi ESG dalam Bisnis Kecil & Lembaga Keuangan Mikro',
            ],
            [
                'year' => 2026,
                'code' => 'B',
                'title' => 'E-learning Berbasis Budaya untuk Pendidikan Komunitas',
            ],
            [
                'year' => 2026,
                'code' => 'C',
                'title' => 'Evaluasi Sistem Manajemen Kinerja Komunitas Berbasis Data',
            ],
            [
                'year' => 2026,
                'code' => 'D',
                'title' => 'Edukasi Mobile Banking & Keuangan Inklusif untuk Masyarakat Rentan',
            ],
            [
                'year' => 2026,
                'code' => 'E',
                'title' => 'Pendampingan Komunitas dalam Pemanfaatan Blockchain untuk Transformasi Visual Budaya',
            ],
            [
                'year' => 2027,
                'code' => 'A',
                'title' => 'Pendampingan Komunitas Budaya Menggunakan AI untuk Pelestarian Warisan Budaya',
            ],
            [
                'year' => 2027,
                'code' => 'B',
                'title' => 'Pengembangan Platform CSR Berbasis Teknologi untuk Perusahaan Lokal',
            ],
            [
                'year' => 2027,
                'code' => 'C',
                'title' => 'Pelatihan Pengelolaan Organisasi Berbasis AI dan Platform Digital',
            ],
            [
                'year' => 2027,
                'code' => 'D',
                'title' => 'Program Kolaborasi Seniman dengan Teknologi',
            ],
            [
                'year' => 2028,
                'code' => 'A',
                'title' => 'Evaluasi Dampak Ekonomi dari Inovasi Teknologi bagi UMKM & Komunitas',
            ],
            [
                'year' => 2028,
                'code' => 'B',
                'title' => 'Penerapan AI untuk Manajemen Perubahan dalam Organisasi Sosial',
            ],
            [
                'year' => 2028,
                'code' => 'C',
                'title' => 'Evaluasi Sistem Pelaporan Keberlanjutan Masyarakat',
            ],
            [
                'year' => 2028,
                'code' => 'D',
                'title' => 'Edukasi Analisis Data Berbasis AI untuk Pelestarian Budaya dan Pengelolaan Lingkungan',
            ],
            [
                'year' => 2028,
                'code' => 'E',
                'title' => 'Program Kolaborasi Lintas Komunitas Berbasis Teknologi untuk Ketahanan Pangan & Sosial',
            ],
        ];
    }
}
