<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Faculty;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Deploy ulang tidak boleh mengosongkan database: di production hanya `migrate` (perubahan baru) yang diizinkan. */
class ProductionDatabaseSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        // Larangan disimpan statis pada kelas perintah; buka lagi agar tes lain tidak terpengaruh.
        DB::prohibitDestructiveCommands(false);

        parent::tearDown();
    }

    public function test_perintah_yang_mengosongkan_database_ditolak_di_production(): void
    {
        $this->bootAppIn('production');
        Faculty::create(['name' => 'Teknik']);

        foreach (['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'db:wipe'] as $command) {
            $this->artisan($command, ['--force' => true])->assertFailed();
        }

        $this->assertDatabaseHas('faculties', ['name' => 'Teknik']);
    }

    public function test_migrate_biasa_tetap_berjalan_di_production(): void
    {
        $this->bootAppIn('production');

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    }

    public function test_perintah_pengosongan_tetap_bisa_dipakai_di_luar_production(): void
    {
        $this->bootAppIn('local');

        $this->artisan('migrate:rollback', ['--force' => true])->assertSuccessful();
    }

    private function bootAppIn(string $environment): void
    {
        $this->app['env'] = $environment;
        (new AppServiceProvider($this->app))->boot();
    }
}
