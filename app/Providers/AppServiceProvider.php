<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Di production, perintah yang mengosongkan database (migrate:fresh, migrate:refresh, migrate:reset,
        // migrate:rollback, db:wipe) ditolak. Deploy cukup menjalankan `migrate`, yang hanya menambah perubahan baru.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Pengaman kedua: bila APP_URL memakai https, semua URL yang dibuat Laravel ikut https
        // walaupun reverse proxy tidak mengirim header X-Forwarded-Proto.
        if (str_starts_with(strtolower((string) config('app.url')), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
