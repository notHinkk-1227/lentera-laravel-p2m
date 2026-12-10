<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Di produksi aplikasi berada di belakang reverse proxy yang mengakhiri HTTPS: URL harus https dan endpoint JavaScript relatif. */
class ReverseProxyHttpsTest extends TestCase
{
    use RefreshDatabase;

    public function test_tautan_memakai_https_bila_proxy_meneruskan_skema_https(): void
    {
        $this->get('http://lentera.test/riset-match', ['X-Forwarded-Proto' => 'https'])
            ->assertOk()
            ->assertSee('href="https://lentera.test/login"', false);
    }

    public function test_tautan_tetap_http_bila_tidak_lewat_proxy(): void
    {
        $this->get('http://lentera.test/riset-match')
            ->assertOk()
            ->assertSee('href="http://lentera.test/login"', false);
    }

    public function test_endpoint_javascript_riset_match_berupa_url_relatif(): void
    {
        $this->get('http://lentera.test/riset-match', ['X-Forwarded-Proto' => 'https'])
            ->assertOk()
            ->assertSee('data-endpoint="/riset-match/cari"', false)
            ->assertSee('data-profile-base="/maestro"', false);
    }
}
