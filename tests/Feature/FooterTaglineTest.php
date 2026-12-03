<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Tulisan di kanan bawah mengikuti tab: MAESTRO di halaman MAESTRO, LENTERA di halaman lain. */
class FooterTaglineTest extends TestCase
{
    use RefreshDatabase;

    private const MAESTRO = 'MAESTRO: Mapping Academic Expertise, Scholar Track-record &amp; Research Output';

    private const LENTERA = 'LENTERA: Layanan Eksplorasi Penelitian, Teknologi &amp; Pengabdian';

    public function test_daftar_dosen_memakai_tulisan_maestro(): void
    {
        $this->get(route('maestro.index'))->assertOk()
            ->assertSee(self::MAESTRO, false)
            ->assertDontSee(self::LENTERA, false);
    }

    public function test_profil_dosen_memakai_tulisan_maestro(): void
    {
        Fixtures::lecturer('Andi Wijaya', 'andi-wijaya');

        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertSee(self::MAESTRO, false)
            ->assertDontSee(self::LENTERA, false);
    }

    public function test_halaman_lain_tetap_memakai_tulisan_lentera(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee(self::LENTERA, false)
            ->assertDontSee(self::MAESTRO, false);
    }
}
