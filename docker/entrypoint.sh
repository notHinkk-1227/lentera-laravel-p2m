#!/bin/sh
set -e
cd /var/www/html

# Persiapan penuh (cek APP_KEY, migrasi, cache) hanya saat menjalankan web server.
# Perintah lain, misalnya `php artisan key:generate --show`, langsung dijalankan apa adanya.
if [ "$1" != "apache2-foreground" ]; then
    exec docker-php-entrypoint "$@"
fi

# Pastikan folder yang bisa ditulis tersedia (penting saat storage di-mount sebagai volume)
mkdir -p storage/app storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

if [ -z "$APP_KEY" ]; then
    echo "ERROR: APP_KEY belum diisi di file .env. Buat dengan: docker compose run --rm --no-deps app php artisan key:generate --show" >&2
    exit 1
fi

# Pastikan format APP_KEY valid: "base64:" diikuti kunci 16 atau 32 byte
key_ok=0
case "$APP_KEY" in
    base64:*)
        key_body="${APP_KEY#base64:}"
        # Hanya karakter base64 yang sah (karakter CR/spasi/kutip akan ditolak, sama seperti Laravel)
        if printf '%s' "$key_body" | grep -Eq '^[A-Za-z0-9+/]+=*$'; then
            key_len=$(printf '%s' "$key_body" | base64 -d 2>/dev/null | wc -c)
            if [ "$key_len" -eq 32 ] || [ "$key_len" -eq 16 ]; then key_ok=1; fi
        fi
        ;;
esac
if [ "$key_ok" -ne 1 ]; then
    echo "ERROR: APP_KEY di .env tidak valid. Harus berbentuk base64:xxxx= (tanpa spasi/tanda kutip, simpan .env dengan format baris LF)." >&2
    echo "Buat ulang dengan: docker compose run --rm --no-deps app php artisan key:generate --show" >&2
    exit 1
fi

# Jalankan artisan sebagai www-data agar file log/cache tidak dimiliki root
artisan() { runuser -u www-data -- php artisan "$@"; }

artisan package:discover --ansi

# Migrasi otomatis setiap container start. Hanya migrasi yang BELUM pernah jalan yang dieksekusi, jadi
# data tidak tersentuh dan database tidak dibangun ulang. Matikan hanya bila perlu: RUN_MIGRATIONS=false.
if [ "$RUN_MIGRATIONS" != "false" ]; then
    artisan migrate --force
fi

# Akun admin utama dari ADMIN_EMAIL/ADMIN_PASSWORD di .env, dibuat hanya bila belum ada (akun lama tidak diubah).
# Kegagalan (mis. sandi terlalu pendek) cukup diperingatkan di log agar situs tetap jalan.
artisan lentera:admin-utama || echo "PERINGATAN: akun admin utama tidak dibuat. Periksa ADMIN_EMAIL dan ADMIN_PASSWORD di .env." >&2

# Buang cache data lama (mis. rekomendasi Riset Match) agar versi baru tidak memakai hasil versi sebelumnya.
# Cache tersimpan di volume storage sehingga tidak ikut hilang saat image di-build ulang.
artisan cache:clear

# Cache untuk performa production
artisan config:cache
artisan route:cache
artisan view:cache

exec docker-php-entrypoint "$@"
