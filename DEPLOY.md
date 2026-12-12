# Panduan Deploy LENTERA dengan Docker

Aplikasi: Laravel 13 (PHP 8.3), database SQL Server. Image aplikasi berisi Apache + PHP 8.3 + driver `pdo_sqlsrv` + ekstensi `zip`. SQL Server ikut dipasang dan dijalankan oleh `docker compose`, jadi tidak perlu instalasi database terpisah. Tidak butuh Node.js.

## Prasyarat server

- Docker Engine 24+ dan Docker Compose v2 (cek: `docker compose version`)
- Akses internet saat build pertama (mengunduh image dan paket)
- RAM minimal 2 GB kosong untuk container SQL Server (syarat dari Microsoft)
- Port 8080 (atau sesuai `APP_PORT`) dan port 14330 (atau sesuai `SQL_HOST_PORT`) bebas

## File yang dibutuhkan dan penempatannya

Semua file Docker diletakkan di **root project**, yaitu folder yang berisi `artisan` dan `composer.json`.

```
lentera-laravel/            <- root project (jalankan semua perintah dari sini)
├── Dockerfile                    <- (baru)
├── docker-compose.yml            <- (baru)
├── .dockerignore                 <- (baru)
├── .env.docker.example           <- (baru)
├── DEPLOY.md                     <- (baru, panduan ini)
├── docker/
│   └── entrypoint.sh             <- (baru, wajib di dalam folder docker/)
├── artisan
├── composer.json
├── app/  config/  database/  public/  routes/  ...   <- kode aplikasi (sudah ada)
└── .env                          <- dibuat saat deploy, JANGAN di-commit
```

| File | Fungsi | Wajib |
|---|---|---|
| `Dockerfile` | Membuat image aplikasi | Ya |
| `docker-compose.yml` | Menjalankan SQL Server, pembuatan database otomatis, dan aplikasi | Ya |
| `docker/entrypoint.sh` | Persiapan saat container start (migrasi, cache) | Ya |
| `.env.docker.example` | Contoh konfigurasi, disalin menjadi `.env` | Ya |
| `.dockerignore` | Mencegah `.env`, `.git`, `tests`, dll. ikut masuk image | Ya (keamanan) |
| `DEPLOY.md` | Panduan ini | Tidak |

## Langkah deploy

### 0. Siapkan kode di server

Ambil project ke server (misalnya `git clone <url-repo>`) atau salin foldernya, pastikan 6 file di atas sudah berada di tempat yang benar, lalu masuk ke folder root project:

```sh
cd lentera-laravel
```

Semua perintah `docker compose` berikut dijalankan dari folder ini.

### 1. Siapkan konfigurasi

```sh
cp .env.docker.example .env
```

Edit `.env` dan isi:

- `APP_URL` : alamat aplikasi yang diakses pengguna
- `DB_PASSWORD` : password akun `sa` SQL Server. Minimal 8 karakter, kombinasi huruf besar, kecil, angka, simbol. Jangan memakai karakter `$`
- `APP_KEY` : diisi pada langkah 2

`DB_HOST`, `DB_USERNAME`, dan `DB_DATABASE` sudah terisi untuk container bawaan (`sqlserver`, `sa`, `lentera`) dan tidak perlu diubah.

### 2. Build image dan buat APP_KEY

```sh
docker compose build
docker compose run --rm --no-deps app php artisan key:generate --show
```

Build pertama membutuhkan beberapa menit. Salin hasil perintah kedua (diawali `base64:`) ke `APP_KEY` di `.env`.

### 3. Jalankan semuanya

```sh
docker compose up -d
```

Urutan start berjalan otomatis:

1. `sqlserver` menyala sampai statusnya sehat (sekitar 30 sampai 60 detik)
2. `db-init` membuat database `lentera` jika belum ada, lalu berhenti
3. `app` menjalankan migrasi (`RUN_MIGRATIONS=true`) lalu melayani web

Pantau dengan:

```sh
docker compose ps
docker compose logs -f app
```

Hasil yang benar: `lentera-sqlserver` dan `lentera-app` berstatus `Up`, sedangkan `lentera-db-init` berstatus `Exited (0)` (normal, tugasnya sudah selesai).

### 4. Isi data awal

```sh
docker compose exec app php artisan db:seed
```

Perintah ini mengisi fakultas, prodi, SDG, dan roadmap. Karena `APP_ENV=production`, akun admin demo **tidak** dibuat.

### 5. Akun admin utama (otomatis)

Akun admin utama dibuat otomatis saat container `app` start, dari isian di `.env`:

```env
ADMIN_NAME="Admin LENTERA"
ADMIN_EMAIL=p2m@contoh.ac.id
ADMIN_PASSWORD=SandiAwalMinimal12
```

- Akun hanya dibuat bila email itu **belum terdaftar**. Deploy berikutnya tidak mengubah akun yang sudah ada, jadi kata sandi yang diganti setelah login tetap berlaku.
- Pastikan di log muncul `Akun admin utama ... dibuat` (`docker compose logs app`). Bila isian salah (mis. sandi kurang dari 12 karakter), log menampilkan PERINGATAN dan situs tetap berjalan; perbaiki `.env` lalu `docker compose up -d`.
- Setelah login pertama, **ganti sandinya** (diketik interaktif sehingga tidak tersimpan di riwayat perintah), lalu kosongkan `ADMIN_PASSWORD` di `.env`. Akunnya tetap ada:

```sh
docker compose exec app php artisan lentera:ganti-password p2m@contoh.ac.id
```

### 6. Verifikasi

- Buka `http://<ip-server>:8080`, halaman beranda LENTERA harus tampil.
- Buka halaman login admin dan masuk dengan akun dari langkah 5.
- Pastikan tidak ada error 500. Jika ada, lihat bagian pemecahan masalah.

## Mengisi data aplikasi

Database production dimulai **kosong**. Data uji di laptop pengembang tidak ikut dipindahkan. Ada tiga jenis data dengan cara pengisian berbeda:

| Jenis data | Cara | Dilakukan oleh |
|---|---|---|
| Data referensi: fakultas, prodi, SDG, roadmap | `php artisan db:seed` (langkah 4), cukup sekali saat deploy | IT |
| Akun admin utama | Otomatis dari `ADMIN_EMAIL` dan `ADMIN_PASSWORD` di `.env` (langkah 5) | IT (isi `.env` sekali) |
| Isi katalog: karya, penulis/dosen | Lewat halaman admin atau perintah impor di bawah | Admin P2M (dan IT untuk impor dari file SINTA) |
| Foto dosen | Halaman admin: Impor massal → tab **Foto dosen** (satu ZIP, nama file = ID SINTA), atau satu per satu di formulir dosen | Admin P2M |

### A. Lewat halaman admin (paling mudah)

1. Login sebagai admin.
2. Tambah karya satu per satu lewat menu karya, atau gunakan **menu Impor** untuk unggah massal.
3. Impor massal: pilih tab jenis datanya di halaman impor (Karya, Buku & HKI, Dosen, Statistik, ID Scholar), unduh template, isi, unggah, periksa pratinjau tiap baris, lalu konfirmasi. Dosen, buku & HKI, statistik, dan ID Scholar juga bisa diisi satu per satu lewat formulir masing-masing. Baris yang bermasalah atau duplikat dilewati dan dilaporkan. Batas ukuran file unggahan 5 MB (maksimal 2000 baris).

### B. Impor data SINTA lewat perintah (alternatif untuk impor besar atau terjadwal)

Untuk Excel ekspor SINTA yang sudah dirapikan (`Data Dosen.xlsx`, `Data BUKU & HKI.xlsx`, dan folder ekspor publikasi Scopus/Google/WOS); format JSON lama (`export-lecturers.json`, `export-works.json`) juga masih didukung. **Urutannya: dosen, lalu karya, lalu statistik.** Tanpa `--apply`, perintah hanya menampilkan rencana dan tidak menyimpan apa pun, jadi selalu jalankan tanpa `--apply` dulu. Sesudah impor, jalankan `php artisan lentera:audit-data` untuk memeriksa penulis ganda atau tidak tersambung.

Di Git Bash (Windows), awali perintah yang memuat path `/tmp/...` dengan `MSYS_NO_PATHCONV=1` supaya path tidak diubah.

```sh
# 1. Salin file ke dalam container
docker compose cp "Data Dosen.xlsx" app:/tmp/dosen.xlsx
docker compose cp "Data BUKU & HKI.xlsx" app:/tmp/buku-hki.xlsx
docker compose cp "Rekap Data Maestro" app:/tmp/statistik

# 2. Lihat rencana (belum menyimpan)
docker compose exec app php artisan lentera:import-dosen /tmp/dosen.xlsx --sertakan-tidak-masuk-daftar

# 3. Simpan, sesuai urutan
docker compose exec app php artisan lentera:import-dosen /tmp/dosen.xlsx --sertakan-tidak-masuk-daftar --apply
docker compose exec app php artisan lentera:import-karya /tmp/buku-hki.xlsx --apply
docker compose exec app php artisan lentera:import-statistik /tmp/statistik --apply

# 4. Hapus file dari container (berisi data pribadi dosen)
docker compose exec app rm -r /tmp/dosen.xlsx /tmp/buku-hki.xlsx /tmp/statistik
```

Perintah ini aman diulang. Nama dosen yang hanya mirip dilewati sampai dikonfirmasi dengan opsi `--link=SINTA_ID=ID_PENULIS`. Data yang hilang dari file tidak dihapus, hanya dilaporkan.

**Penting:** file ekspor SINTA berisi NIDN yang tidak boleh dibuka ke publik. Jangan simpan di repo Git dan jangan kirim lewat kanal publik. Hapus dari container dan dari server setelah impor.

Setelah data terisi, lakukan backup database (perintahnya ada di bagian "Memperbarui ke versi baru", langkah 1).

## Akses

Aplikasi tersedia di `http://<ip-server>:8080` (port diatur `APP_PORT`). Untuk domain dan HTTPS, pasang reverse proxy (Nginx/Traefik/IIS ARR) di depan container ini. Container hanya menyediakan HTTP.

### HTTPS di belakang reverse proxy

Bila situs diakses lewat `https://` sementara HTTPS diakhiri di reverse proxy, atur tiga hal ini. Tanpa ketiganya, Riset Match dan pencarian penulis di panel admin bisa gagal dengan error *Mixed Content* di console browser, karena aplikasi mengira request-nya `http`.

1. **Proxy wajib meneruskan header `X-Forwarded-Proto: https`** (dan sebaiknya `X-Forwarded-Host` serta `X-Forwarded-For`).
   - Nginx: `proxy_set_header X-Forwarded-Proto $scheme;`
   - IIS ARR: buat server variable `HTTP_X_FORWARDED_PROTO` bernilai `https` (URL Rewrite, aksi *Route to server farm*).
   - Cloudflare dan Traefik mengirimnya otomatis.
2. **Isi `APP_URL` dengan alamat https** di `.env`, misalnya `APP_URL=https://lentera-maestro.widyatama.ac.id`. Bila `APP_URL` berawalan `https://`, aplikasi memaksa semua URL buatannya memakai https.
3. **Opsional: batasi proxy yang dipercaya** dengan `TRUSTED_PROXIES=IP_PROXY` (beberapa IP dipisahkan koma). Bawaannya `*` (percayai semua), yang aman bila port 8080 container hanya bisa dijangkau dari proxy.

Setelah mengubah `.env`, jalankan ulang container (`docker compose up -d`). Cek hasilnya:

```sh
curl -s https://NAMA-DOMAIN/riset-match | grep -o 'href="[^"]*login"'
```

Hasilnya harus berawalan `https://`.

Untuk membuka database dari komputer server (SSMS/DBeaver): server `127.0.0.1,14330`, user `sa`, password sesuai `DB_PASSWORD`. Port ini hanya bisa diakses dari komputer itu sendiri.

## Operasional

| Kebutuhan | Perintah |
|---|---|
| Lihat log | `docker compose logs -f app` |
| Restart aplikasi | `docker compose restart app` |
| Update versi baru | Lihat bagian "Memperbarui ke versi baru" (backup, `git pull`, `docker compose up -d --build app`) |
| Masuk container | `docker compose exec app bash` |
| Hentikan | `docker compose down` (data aman di volume) |

## Memperbarui ke versi baru

**Database tidak dibangun ulang.** Database dibuat sekali saat deploy pertama; setiap pembaruan memakai database yang sama dan datanya tetap utuh. Saat container `app` start, ia otomatis:

1. menjalankan `migrate --force`, yang hanya mengeksekusi migrasi yang **belum pernah jalan** (mis. kolom atau indeks baru). Bila tidak ada migrasi baru, database tidak berubah sama sekali;
2. membersihkan cache data lama (`cache:clear`);
3. membangun ulang cache config, route, dan view.

Kode aplikasi dibakukan ke dalam image, jadi perubahan baru **tidak terbaca sebelum image di-build ulang**. Langkahnya:

### Langkah

**1. Backup dulu.**

Jalankan dari folder root project di server. Perintah memakai password SQL Server yang sudah ada di dalam container (`$MSSQL_SA_PASSWORD`), jadi tidak perlu mengetik `DB_PASSWORD` dan tidak tersimpan di riwayat perintah. Ganti `lentera` bila `DB_DATABASE` di `.env` berbeda.

```sh
BK=../lentera-backup            # di luar folder project, supaya tidak ikut masuk image Docker atau repo Git
mkdir -p "$BK"
TS=$(date +%Y%m%d_%H%M)

# 1. Database: dibuat di dalam container, lalu disalin keluar ke server
docker exec lentera-sqlserver mkdir -p /var/opt/mssql/backup
docker exec -e TS="$TS" lentera-sqlserver sh -c "/opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -P \"\$MSSQL_SA_PASSWORD\" -C -b -Q \"BACKUP DATABASE [lentera] TO DISK = N'/var/opt/mssql/backup/lentera_\$TS.bak' WITH INIT, CHECKSUM\""
docker cp lentera-sqlserver:/var/opt/mssql/backup/lentera_$TS.bak "$BK"/

# 2. Foto dosen dan file unggahan (hanya ada di volume lentera_storage, bukan di database)
docker compose exec -T app tar czf - -C /var/www/html/storage app > "$BK/storage_$TS.tar.gz"

# 3. Catat versi kode yang sedang berjalan, untuk rollback
git rev-parse --short HEAD > "$BK/versi_$TS.txt"

ls -lh "$BK"        # pastikan tidak ada file berukuran 0
```

Berkas backup berisi data pribadi dosen, jadi jangan dimasukkan ke repo Git. Salin juga ke tempat lain (komputer lain atau penyimpanan kampus); backup yang hanya ada di server yang sama ikut hilang bila server rusak. Di Git Bash (Windows), awali perintah dengan `MSYS_NO_PATHCONV=1` supaya path `/var/...` tidak diubah.

**2. Ambil kode versi baru.** `git pull`. **Jangan menimpa `.env`**; bandingkan dengan `.env.docker.example` untuk melihat apakah ada variabel baru.

**3. Build dan jalankan hanya container aplikasi.**

```sh
docker compose up -d --build app
docker compose logs -f app        # pantau sampai tidak ada error
```

Container `sqlserver` dan kedua volume tidak disentuh.

**4. Verifikasi.** `docker compose ps` harus menampilkan `lentera-app` dan `lentera-sqlserver` berstatus `Up`. Buka beranda, coba tombol ID/EN, login admin, lalu buka Dasbor dan satu profil dosen (`/maestro/<slug>`).

### Rollback bila versi baru bermasalah

Pertama, cek apakah deploy tadi menjalankan migrasi baru:

```sh
docker compose logs --since 1h app | grep -i migrat
```

- **Tidak ada migrasi baru** (tidak ada baris `DONE`; hanya `Nothing to migrate`): cukup kembalikan kode.
  ```sh
  git checkout <versi-lama>            # lihat $BK/versi_<tanggal>.txt
  docker compose up -d --build app
  ```
- **Ada migrasi yang berjalan**: kembalikan kode **dan** database. `migrate:rollback` ditolak di production, jadi jalan satunya adalah memulihkan backup. Data yang dimasukkan sesudah backup ikut hilang.
  ```sh
  docker compose stop app
  git checkout <versi-lama>

  # Pulihkan database
  BK=../lentera-backup
  TS=<tanggal-backup>                  # mis. 20261212_0930
  docker cp "$BK/lentera_$TS.bak" lentera-sqlserver:/var/opt/mssql/backup/
  docker exec -e TS="$TS" lentera-sqlserver sh -c "/opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -P \"\$MSSQL_SA_PASSWORD\" -C -b -Q \"ALTER DATABASE [lentera] SET SINGLE_USER WITH ROLLBACK IMMEDIATE; RESTORE DATABASE [lentera] FROM DISK = N'/var/opt/mssql/backup/lentera_\$TS.bak' WITH REPLACE; ALTER DATABASE [lentera] SET MULTI_USER\""

  docker compose up -d --build app
  ```
  Bila muncul *Permission denied* saat restore, jalankan `docker exec -u root lentera-sqlserver chmod 644 /var/opt/mssql/backup/lentera_$TS.bak` lalu ulangi.
- **Foto dosen hilang atau rusak** (jarang; biasanya hanya bila volume terhapus): setelah container `app` naik, pulihkan dari backup.
  ```sh
  docker compose exec -T app tar xzf - -C /var/www/html/storage < "$BK/storage_$TS.tar.gz"
  docker compose restart app
  ```

Setelah rollback, verifikasi lagi: beranda, login admin, dan satu profil dosen.

**Dilarang di production** (menghapus atau menimpa data):

| Perintah | Akibat |
|---|---|
| `php artisan migrate:fresh` / `migrate:refresh` / `migrate:reset` / `migrate:rollback` / `db:wipe` | Menghapus tabel. Aplikasi **menolak** perintah ini bila `APP_ENV=production` |
| `docker compose down -v` | Menghapus volume database dan foto dosen |
| `php artisan db:seed` setelah deploy pertama | Tidak diperlukan; data referensi cukup diisi sekali |

`RUN_MIGRATIONS=false` di `.env` hanya dipakai bila migrasi sengaja ingin ditunda; jalankan `docker compose exec app php artisan migrate --force` secara manual setelahnya.

Impor lewat web dibatasi 300 detik per request dan file maksimal 10 MB (statistik: sampai 20 file; ZIP foto dosen: 40 MB). Untuk file yang jauh lebih besar, pakai perintah di bagian B.

## Data yang tersimpan

- `lentera_storage` : sesi, log, file sementara impor, dan foto dosen yang diunggah admin
- `lentera_sqldata` : data SQL Server

Backup database wajib dijadwalkan, misalnya dengan `BACKUP DATABASE` atau backup volume `lentera_sqldata`. Foto dosen unggahan hanya ada di volume `lentera_storage` (bukan di database), jadi volume itu perlu ikut di-backup. `docker compose down -v` akan **menghapus semua data**, jangan dipakai kecuali memang ingin mengosongkan.

## Pemecahan masalah

| Gejala | Penyebab umum |
|---|---|
| Container `app` langsung berhenti, pesan `APP_KEY belum diisi` | `APP_KEY` di `.env` kosong |
| Halaman 500, log berisi `Unsupported cipher or incorrect key length` | Format `APP_KEY` di `.env` salah (awalan `base64:` hilang, ada spasi/tanda kutip, atau `.env` berformat CRLF). Buat ulang kunci, lalu `docker compose up -d --force-recreate app` |
| `variable DB_PASSWORD is not set` saat menjalankan compose | File `.env` belum dibuat atau `DB_PASSWORD` kosong |
| `ports are not available` saat start `sqlserver` | Port di komputer host bentrok. Ganti `SQL_HOST_PORT` di `.env` (mis. `14331`), lalu `docker compose up -d` |
| Error koneksi / `certificate verify failed` | Pastikan `DB_TRUST_SERVER_CERTIFICATE=true` |
| `Login failed for user` | `DB_PASSWORD` diubah setelah SQL Server pertama kali dibuat (lihat catatan di bawah) |
| `Cannot open database "lentera"` | `db-init` gagal. Cek `docker compose logs db-init` |
| `sqlserver` tidak pernah sehat / restart terus | RAM kurang dari 2 GB, atau password tidak memenuhi syarat kompleksitas. Cek `docker compose logs sqlserver` |
| Halaman 500 | Cek `docker compose logs app` |
| Impor lewat web berhenti atau muncul 504 | File terlalu besar atau proses melewati batas waktu. Pecah file, atau pakai perintah impor (bagian B) |
| Foto dosen tidak tampil setelah update | Pastikan volume `lentera_storage` tidak ikut terhapus (`docker compose down -v`). Foto disajikan lewat `/foto-dosen/...` dari volume itu |

**Catatan password:** SQL Server hanya membaca `DB_PASSWORD` saat pertama kali dibuat. Jika password diganti belakangan, ubah juga di dalam SQL Server, atau kosongkan data awal dengan `docker compose down -v` (hanya jika data belum penting).

## Memakai SQL Server milik sendiri (opsional)

Jika IT sudah punya SQL Server dan tidak ingin memakai container bawaan: isi `DB_HOST`, `DB_USERNAME`, `DB_PASSWORD`, dan `DB_DATABASE` dengan data server tersebut (database kosong harus dibuat manual), lalu hapus service `sqlserver` dan `db-init` serta bagian `depends_on` pada service `app` di `docker-compose.yml`.
