<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Halaman Riset Match yang berdiri sendiri dan terbuka untuk umum. */
class RisetMatchPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_terbuka_tanpa_login(): void
    {
        $this->get(route('riset-match'))->assertOk()->assertSee('Riset Match');
    }

    public function test_menu_riset_match_ada_di_navbar_setelah_maestro(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSeeInOrder(['>MAESTRO<', '>Riset Match<'], false);
    }

    public function test_profil_dosen_tidak_memuat_riset_match(): void
    {
        Fixtures::lecturer('Andi Wijaya', 'andi-wijaya');

        $this->get(route('maestro.show', 'andi-wijaya'))->assertOk()
            ->assertDontSee('id="riset-match"', false);
    }
}
