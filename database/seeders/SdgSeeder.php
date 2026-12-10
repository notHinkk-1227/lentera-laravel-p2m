<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Sdg;
use Illuminate\Database\Seeder;

/** 17 Tujuan Pembangunan Berkelanjutan. Aman dijalankan berulang. Data dari lib/sdg.ts. */
class SdgSeeder extends Seeder
{
    public function run(): void
    {
        $sdgs = [
            [
                'number' => 1,
                'name' => 'Tanpa Kemiskinan',
                'short_name' => 'Tanpa Kemiskinan',
            ],
            [
                'number' => 2,
                'name' => 'Tanpa Kelaparan',
                'short_name' => 'Tanpa Kelaparan',
            ],
            [
                'number' => 3,
                'name' => 'Kehidupan Sehat dan Sejahtera',
                'short_name' => 'Hidup Sehat',
            ],
            [
                'number' => 4,
                'name' => 'Pendidikan Berkualitas',
                'short_name' => 'Pendidikan',
            ],
            [
                'number' => 5,
                'name' => 'Kesetaraan Gender',
                'short_name' => 'Kesetaraan Gender',
            ],
            [
                'number' => 6,
                'name' => 'Air Bersih dan Sanitasi Layak',
                'short_name' => 'Air Bersih',
            ],
            [
                'number' => 7,
                'name' => 'Energi Bersih dan Terjangkau',
                'short_name' => 'Energi Bersih',
            ],
            [
                'number' => 8,
                'name' => 'Pekerjaan Layak dan Pertumbuhan Ekonomi',
                'short_name' => 'Pekerjaan Layak',
            ],
            [
                'number' => 9,
                'name' => 'Industri, Inovasi, dan Infrastruktur',
                'short_name' => 'Industri & Inovasi',
            ],
            [
                'number' => 10,
                'name' => 'Berkurangnya Kesenjangan',
                'short_name' => 'Kesenjangan',
            ],
            [
                'number' => 11,
                'name' => 'Kota dan Permukiman yang Berkelanjutan',
                'short_name' => 'Kota Berkelanjutan',
            ],
            [
                'number' => 12,
                'name' => 'Konsumsi dan Produksi yang Bertanggung Jawab',
                'short_name' => 'Konsumsi & Produksi',
            ],
            [
                'number' => 13,
                'name' => 'Penanganan Perubahan Iklim',
                'short_name' => 'Perubahan Iklim',
            ],
            [
                'number' => 14,
                'name' => 'Ekosistem Lautan',
                'short_name' => 'Ekosistem Laut',
            ],
            [
                'number' => 15,
                'name' => 'Ekosistem Daratan',
                'short_name' => 'Ekosistem Darat',
            ],
            [
                'number' => 16,
                'name' => 'Perdamaian, Keadilan, dan Kelembagaan yang Tangguh',
                'short_name' => 'Keadilan & Kelembagaan',
            ],
            [
                'number' => 17,
                'name' => 'Kemitraan untuk Mencapai Tujuan',
                'short_name' => 'Kemitraan',
            ],
        ];

        foreach ($sdgs as $sdg) {
            Sdg::updateOrCreate(
                ['number' => $sdg['number']],
                ['name' => $sdg['name'], 'short_name' => $sdg['short_name']],
            );
        }

        $this->command?->info('Seed SDG selesai: '.Sdg::count().' tujuan (harusnya 17).');
    }
}
