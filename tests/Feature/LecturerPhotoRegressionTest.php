<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Repositories\WorkRepository;
use App\Services\LecturerImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Foto dan bio dosen yang diisi admin harus bertahan saat impor ulang, dan foto Riset Match mengikuti host permintaan. */
class LecturerPhotoRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_impor_ulang_dosen_tidak_menghapus_foto_unggahan_admin(): void
    {
        $dosen = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, [
            'sinta_id' => '1001', 'photo_url' => 'foto-dosen/abc-123.png', 'bio' => 'Bio manual.',
        ]);

        $path = tempnam(sys_get_temp_dir(), 'dsn').'.json';
        file_put_contents($path, json_encode([['sintaId' => '1001', 'slug' => 'andi-wijaya', 'name' => 'Andi Wijaya']]));

        $service = app(LecturerImportService::class);
        $service->apply($service->plan($path));
        @unlink($path);

        $profile = $dosen->lecturerProfile()->first();
        $this->assertSame('foto-dosen/abc-123.png', $profile->photo_url);
        $this->assertSame('Bio manual.', $profile->bio);
    }

    public function test_file_impor_yang_membawa_foto_tetap_mengubahnya(): void
    {
        $dosen = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['sinta_id' => '1001', 'photo_url' => 'images/dosen/lama.jpg']);

        $path = tempnam(sys_get_temp_dir(), 'dsn').'.json';
        file_put_contents($path, json_encode([['sintaId' => '1001', 'slug' => 'andi-wijaya', 'name' => 'Andi Wijaya', 'photoUrl' => 'images/dosen/baru.jpg']]));

        $service = app(LecturerImportService::class);
        $service->apply($service->plan($path));
        @unlink($path);

        $this->assertSame('images/dosen/baru.jpg', $dosen->lecturerProfile()->first()->photo_url);
    }

    public function test_foto_riset_match_mengikuti_host_permintaan_walau_cache_terisi_host_lain(): void
    {
        $andi = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya', true, null, ['photo_url' => 'foto-dosen/abc-123.png']);
        $budi = Fixtures::lecturer('Budi Santoso', 'budi-santoso', true, null, ['photo_url' => 'foto-dosen/def-456.png']);
        foreach ([['A-1', $andi], ['B-1', $budi]] as [$key, $dosen]) {
            (new WorkRepository)->saveFromSinta(null, ['external_key' => $key, 'type' => 'RESEARCH', 'year' => 2025, 'title' => 'Blockchain Koperasi '.$key], [$dosen->id]);
        }

        $this->getJson('http://host-a.test/riset-match/cari?q=blockchain')->assertOk();
        $photos = array_filter(array_column($this->getJson('http://host-b.test/riset-match/cari?q=blockchain')->assertOk()->json('results'), 'photo'));

        $this->assertNotEmpty($photos);
        foreach ($photos as $photo) {
            $this->assertStringStartsWith('http://host-b.test/', $photo);
        }
    }
}
