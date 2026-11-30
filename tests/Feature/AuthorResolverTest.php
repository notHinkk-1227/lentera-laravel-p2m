<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AuthorType;
use App\Models\Author;
use App\Models\AuthorAlias;
use App\Services\AuthorResolver;
use App\Support\AuthorMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Aturan "nama ini orang yang mana": satu tempat, deterministik, tidak pernah menebak di antara beberapa kandidat. */
class AuthorResolverTest extends TestCase
{
    use RefreshDatabase;

    private function resolver(): AuthorResolver
    {
        return new AuthorResolver;
    }

    public function test_gelar_dan_tanda_baca_berbeda_menunjuk_orang_yang_sama(): void
    {
        $andi = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya');

        $match = $this->resolver()->resolve('Dr. Andi Wijaya, M.T.', AuthorType::Dosen);

        $this->assertSame(AuthorMatch::EXACT, $match->how);
        $this->assertSame($andi->id, $match->author->id);
        $this->assertSame(1, Author::query()->count());
    }

    public function test_tipe_berbeda_tidak_disatukan_dan_dibuat_terpisah(): void
    {
        $andi = Fixtures::lecturer('Andi Wijaya', 'andi-wijaya');

        $match = $this->resolver()->resolve('Andi Wijaya', AuthorType::Mahasiswa);

        $this->assertSame(AuthorMatch::CREATED, $match->how);
        $this->assertNotSame($andi->id, $match->author->id);
    }

    public function test_urutan_nama_terbalik_dan_singkatan_disatukan_ke_dosen_sinta_dan_dicatat_sebagai_alias(): void
    {
        $andi = Fixtures::lecturer('Andi Pratama Wijaya', 'andi-pratama-wijaya');
        $resolver = $this->resolver();

        $reversed = $resolver->resolve('Wijaya Andi Pratama', AuthorType::Dosen);
        $short = $resolver->resolve('A. P. Wijaya', AuthorType::Dosen);
        $noMiddle = $resolver->resolve('Andi Wijaya', AuthorType::Dosen);

        foreach ([$reversed, $short, $noMiddle] as $match) {
            $this->assertSame(AuthorMatch::FUZZY, $match->how);
            $this->assertSame($andi->id, $match->author->id);
        }
        $this->assertSame(1, Author::query()->count(), 'tidak boleh ada penulis hantu');
        $this->assertSame(3, AuthorAlias::query()->where('author_id', $andi->id)->where('origin', 'AUTO')->count());

        // Pemakaian berikutnya langsung lewat alias.
        $this->assertSame(AuthorMatch::ALIAS, (new AuthorResolver)->resolve('Andi Wijaya', AuthorType::Dosen)->how);
    }

    public function test_beda_inisial_spasi_atau_apostrof_disatukan_ke_dosen(): void
    {
        $ait = Fixtures::lecturer('R. Ait Novatiani', 'ait');
        $robertus = Fixtures::lecturer('Robertus Ary Novianto', 'robertus');
        $saadah = Fixtures::lecturer("Sa'adah", 'saadah');
        $resolver = $this->resolver();

        $this->assertSame($ait->id, $resolver->resolve('Ait Novatiani', AuthorType::Dosen)->author->id);
        $this->assertSame($robertus->id, $resolver->resolve('Robertus Arynovianto', AuthorType::Dosen)->author->id);
        $this->assertSame($saadah->id, $resolver->resolve('Saadah', AuthorType::Dosen)->author->id);
        $this->assertSame(3, Author::query()->count());
    }

    public function test_dua_dosen_bernama_sama_dipilih_yang_profilnya_publik(): void
    {
        $resmi = Fixtures::lecturer('Mario Rinaldi', 'mario-rinaldi');
        Fixtures::lecturer('Mario Rinaldi', 'mario-rinaldi-2', false);

        $match = $this->resolver()->resolve('Mario Rinaldi', AuthorType::Dosen);

        $this->assertSame(AuthorMatch::EXACT, $match->how);
        $this->assertSame($resmi->id, $match->author->id);
    }

    public function test_pratinjau_tidak_menulis_apa_pun(): void
    {
        Fixtures::lecturer('Andi Pratama Wijaya', 'andi');
        $resolver = $this->resolver();

        $fuzzy = $resolver->resolve('Wijaya Andi Pratama', AuthorType::Dosen, null, create: false, learn: false);
        $baru = $resolver->resolve('Orang Baru', AuthorType::Dosen, null, create: false, learn: false);

        $this->assertSame(AuthorMatch::FUZZY, $fuzzy->how);
        $this->assertNull($baru->author);
        $this->assertSame(0, AuthorAlias::query()->count());
        $this->assertSame(1, Author::query()->count());
    }

    public function test_beberapa_kandidat_sama_kuat_tidak_ditebak(): void
    {
        Fixtures::lecturer('Andi Pratama Wijaya', 'andi-pratama');
        Fixtures::lecturer('Andi Saputra Wijaya', 'andi-saputra');

        $match = $this->resolver()->resolve('Andi Wijaya', AuthorType::Dosen);

        $this->assertTrue($match->isAmbiguous());
        $this->assertNull($match->author);
        $this->assertCount(2, $match->candidates);
        $this->assertSame(2, Author::query()->count());
    }

    public function test_nama_yang_tidak_dikenal_dibuat_baru_dan_dosen_ditandai_belum_terverifikasi(): void
    {
        $dosen = $this->resolver()->resolve('Orang Baru', AuthorType::Dosen);
        $luar = $this->resolver()->resolve('Tamu Luar', AuthorType::Eksternal, 'Universitas Lain');

        $this->assertSame(AuthorMatch::CREATED, $dosen->how);
        $this->assertTrue($dosen->unverifiedLecturer);
        $this->assertFalse($luar->unverifiedLecturer);
        $this->assertSame('Universitas Lain', $luar->author->affiliation);
    }

    public function test_nama_yang_sama_dalam_satu_proses_tidak_membuat_dua_penulis(): void
    {
        $resolver = $this->resolver();

        $first = $resolver->resolve('Tamu Luar', AuthorType::Eksternal);
        $second = $resolver->resolve('tamu  luar', AuthorType::Eksternal);

        $this->assertSame($first->author->id, $second->author->id);
        $this->assertSame(1, Author::query()->count());
    }

    public function test_nama_kosong_atau_hanya_gelar_ditolak(): void
    {
        $this->assertTrue($this->resolver()->resolve('  ', AuthorType::Dosen)->isAmbiguous());
    }
}
