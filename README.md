# LENTERA

Katalog karya penelitian dan pengabdian kepada masyarakat (PkM). Pengunjung bisa mencari dan membuka karya tanpa login. Admin mengelola karya satu per satu atau lewat impor massal, serta mengelola data penulis, fakultas, dan program studi. LENTERA tidak menyimpan berkas karya, hanya menaut ke situs asalnya.

Modul MAESTRO di `/maestro` menampilkan direktori dan profil dosen dari data SINTA: statistik indeks, karya, dan jaringan kolaborasi. Riset Match untuk mencari rekan kolaborasi punya halaman sendiri di `/riset-match` yang terbuka untuk umum.

Dibangun dengan Laravel 13 dan Bootstrap. Aset tampilan ada langsung di `public/`, jadi tidak perlu Node.js atau proses build.

## Kebutuhan

- PHP 8.3 atau lebih baru, dengan ekstensi `zip` untuk membaca file `.xlsx`
- Composer
- SQL Server (ekstensi `pdo_sqlsrv`) atau SQLite (ekstensi `pdo_sqlite`)

## Memasang

```sh
composer setup
php artisan db:seed
composer dev
```

`composer setup` memasang dependensi, membuat `.env`, dan menjalankan migrasi. Aplikasi lalu berjalan di alamat yang ditampilkan `composer dev`.

`.env.example` memakai SQLite. Untuk SQL Server, atur `DB_CONNECTION=sqlsrv` beserta kolom `DB_*` lainnya di `.env` sebelum menjalankan migrasi.

`db:seed` mengisi fakultas, prodi, SDG, dan roadmap. Di lingkungan `local` dan `testing`, perintah ini juga membuat akun admin dan karya contoh; akunnya tertulis di `database/seeders/DemoSeeder.php`. Di production, akun admin perlu dibuat sendiri. Jangan menjalankan `db:seed` dengan `APP_ENV=local` pada database yang berisi data asli, karena akun demo berkata sandi publik akan dibuat lagi.

LENTERA tidak punya reset kata sandi lewat email. Untuk mengganti kata sandi admin:

```sh
php artisan lentera:ganti-password email@admin
```

## Impor massal

Semua data bisa diisi dengan dua cara, tanpa perantara pengembang:

- **Input manual** untuk beberapa data: karya, buku & HKI, dosen (ID SINTA, Scopus, dan Scholar, bio, foto, dan statistik indeks, berguna untuk dosen yang tidak ada di SINTA), serta angka statistik publikasi punya formulir sendiri di panel admin. Foto dosen unggahan disimpan di `storage` dan disajikan lewat `/foto-dosen/...`, jadi ikut bertahan di volume Docker.
- **Impor massal** lewat menu Impor massal, satu tab per jenis: Karya, Buku & HKI, Dosen, Statistik, ID Scholar. Unduh template (Statistik memakai file ekspor SINTA apa adanya), isi, unggah, periksa pratinjau tiap baris, lalu konfirmasi. Tidak ada yang disimpan sebelum konfirmasi. Baris yang bermasalah atau duplikat dilewati dan dilaporkan; pada impor dosen, nama yang hanya mirip penulis lama menunggu keputusan admin lewat kotak centang.

Perintah di bawah tetap tersedia untuk impor besar atau terjadwal.

## Memperbarui data SINTA

Urutan: dosen lebih dulu, lalu karya, lalu angka publikasi. Tanpa `--apply`, perintah hanya menampilkan rencana dan tidak menyimpan apa pun.

```sh
# 1. Dosen: Excel ekspor SINTA yang sudah dirapikan (atau export-lecturers.json)
php artisan lentera:import-dosen "Data Dosen.xlsx" --sertakan-tidak-masuk-daftar --apply

# 2. Karya: Excel "Data BUKU & HKI" (atau export-works.json dari SINTA)
php artisan lentera:import-karya "Data BUKU & HKI.xlsx" --apply

# 3. Angka publikasi universitas per tahun (folder berisi export_scopus/google/wos_publication_TAHUN_*.xlsx)
php artisan lentera:import-statistik "Rekap Data Maestro" --apply

# 4. Tautan profil Google Scholar dosen: CSV dengan kolom sinta_id dan gs_url_atau_id (ID atau URL profil)
php artisan lentera:import-scholar gs_ids.csv --apply
```

`lentera:import-scholar` mencocokkan dosen lewat ID SINTA dan menyimpan ID Scholar-nya (`lecturer_profiles.scholar_id`, unik di database). Baris kosong, ID tidak valid, dosen tidak ditemukan, atau ID yang sudah dipakai dosen lain dilewati dan dilaporkan; ID yang akan diganti ditampilkan sebelum disimpan. Di profil dosen, kartu Scopus dan Google Scholar berada di atas empat kartu jumlah karya. Kartu Google Scholar memuat tombol ke profil Scholar dosen; tautan Scopus disusun dari `scopus_author_id`, yang belum punya impor, jadi kartu Scopus belum menampilkan tautan.

Karya penelitian dan PkM tahun berjalan diisi lewat menu impor di panel admin (template Excel dari halaman impor).

Catatan data:

- **Dosen.** Sheet `Export Authors` adalah daftar resmi dan tampil publik. Sheet `Tidak Masuk Daftar` (opsi `--sertakan-tidak-masuk-daftar`) dimasukkan sebagai profil **tersembunyi**, supaya karya yang menyebut mereka tetap tersambung. Nama diambil dari `NAMA LENGKAP` tanpa gelar. NIDN, NUPTK, dan NRK tidak pernah dibaca.
- **Prodi.** Nama prodi dari SINTA diterjemahkan lewat tabel `study_program_aliases` (diisi `StudyProgramAliasSeeder`). Kalau ada nama baru, tambahkan sebagai baris alias; kode tidak perlu diubah.
- **Buku dan HKI.** Dosen ditautkan lewat nama (urutan terbalik, singkatan, dan salah ketik kecil dikenali). Karya yang tidak punya dosen terdata tetap masuk, dengan daftar penulis asli di kolom `authors_text`. Identitas HKI/buku adalah nomornya (`external_key`), bukan judul: dua HKI berjudul sama pada tahun sama adalah dua karya.
- **Statistik publikasi.** Google Scholar mengekspor satu baris per dosen untuk karya yang sama, jadi yang ditampilkan adalah jumlah judul unik; jumlah baris mentah tetap disimpan.
- Semua perintah aman diulang. Nama dosen yang hanya mirip dan tidak pasti dilewati sampai dikonfirmasi dengan `--link=SINTA_ID=ID_PENULIS`. Data yang hilang dari file tidak dihapus, hanya dilaporkan.

File ekspor berisi data pribadi dosen (NIDN dan sejenisnya). Jangan menyimpannya di dalam repo.

## Apa yang tampil di mana

- **Katalog LENTERA, pencarian, beranda, dan halaman rincian karya**: hanya penelitian dan PkM.
- **HKI dan buku**: hanya jumlahnya per dosen yang tampil di profil MAESTRO (empat kartu statistik: Penelitian, PkM, HKI, Buku). Judulnya tidak masuk daftar karya, tidak membentuk jaringan kolaborasi, tidak ikut Riset Match, dan tidak punya halaman rincian. Datanya masuk lewat impor SINTA (`lentera:import-karya`), tidak lewat panel admin.
- **Panel admin** mengelola penelitian dan PkM saja.

## Menjaga kualitas data

Satu tabel `works` menampung semua karya (penelitian, PkM, HKI, buku). Penulis disimpan sebagai identitas (`authors`); ia dosen bila punya profil di `lecturer_profiles`. Nama dicocokkan oleh `AuthorResolver`: alias yang sudah dikenal, nama persis (tanpa gelar), lalu dosen yang mirip (urutan terbalik, singkatan, nama tengah dihilangkan, salah ketik kecil). Bila ada lebih dari satu kandidat, nama ditolak dan tidak pernah ditebak.

```sh
php artisan lentera:audit-data               # laporkan penulis hantu, karya tanpa penulis/prodi, nama kembar
php artisan lentera:audit-data --perbaiki    # gabungkan penulis hantu yang kandidat dosennya tunggal
php artisan lentera:gabung-penulis ID_LAMA ID_TETAP
```

Duplikat dicegah di database: unique (jenis, tahun, judul ternormalisasi), DOI, kunci SINTA, posisi penulis, satu penulis korespondensi per karya, dan alias nama.

## Pengembangan

```sh
php artisan test --compact
vendor/bin/pint --dirty
```

Test memakai SQLite in-memory, jadi tidak menyentuh database di `.env`.

Alur kode: controller di `app/Http/Controllers` memanggil service di `app/Services` untuk aturan bisnis, dan semua akses database lewat `app/Repositories`.
