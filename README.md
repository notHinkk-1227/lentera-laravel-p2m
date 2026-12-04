# LENTERA

Katalog karya penelitian dan pengabdian kepada masyarakat (PkM). Pengunjung bisa mencari dan membuka karya tanpa login. Admin mengelola karya satu per satu atau lewat impor massal, serta mengelola data penulis, fakultas, dan program studi. LENTERA tidak menyimpan berkas karya, hanya menaut ke situs asalnya.

Modul MAESTRO di `/maestro` menampilkan direktori dan profil dosen dari data SINTA: statistik indeks, karya penelitian dan PkM, jaringan kolaborasi, dan Riset Match untuk mencari rekan kolaborasi. HKI dan buku hanya ditampilkan sebagai jumlah per dosen.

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

Admin mengunggah file `.xlsx` atau `.csv` di menu impor, memeriksa pratinjau tiap baris, lalu mengonfirmasi. Baris yang bermasalah atau duplikat dilewati dan dilaporkan. Template tersedia di halaman impor.

## Memperbarui data SINTA

Urutan: dosen lebih dulu, lalu karya, lalu angka publikasi. Tanpa `--apply`, perintah hanya menampilkan rencana dan tidak menyimpan apa pun.

```sh
# 1. Dosen: Excel ekspor SINTA yang sudah dirapikan (atau export-lecturers.json)
php artisan lentera:import-dosen "Data Dosen.xlsx" --sertakan-tidak-masuk-daftar --apply

# 2. Karya: Excel "Data BUKU & HKI" (atau export-works.json dari SINTA)
php artisan lentera:import-karya "Data BUKU & HKI.xlsx" --apply

# 3. Angka publikasi universitas per tahun (folder berisi export_scopus/google/wos_publication_TAHUN_*.xlsx)
php artisan lentera:import-statistik "Rekap Data Maestro" --apply
```

Karya penelitian dan PkM tahun berjalan diisi lewat menu impor di panel admin (template Excel dari halaman impor).

Catatan data:

- **Dosen.** Sheet `Export Authors` adalah daftar resmi dan tampil publik. Sheet `Tidak Masuk Daftar` (opsi `--sertakan-tidak-masuk-daftar`) dimasukkan sebagai profil **tersembunyi**, supaya karya yang menyebut mereka tetap tersambung. Nama diambil dari `NAMA LENGKAP` tanpa gelar. NIDN, NUPTK, dan NRK tidak pernah dibaca.
- **Prodi.** Nama prodi dari SINTA diterjemahkan lewat tabel `study_program_aliases` (diisi `StudyProgramAliasSeeder`). Kalau ada nama baru, tambahkan sebagai baris alias; kode tidak perlu diubah.
- **Buku dan HKI.** Dosen ditautkan lewat nama (urutan terbalik, singkatan, dan salah ketik kecil dikenali). Karya yang tidak punya dosen terdata tetap masuk, dengan daftar penulis asli di kolom `authors_text`. Identitas HKI/buku adalah nomornya (`external_key`), bukan judul: dua HKI berjudul sama pada tahun sama adalah dua karya.
- **Impor HKI & Buku lewat panel admin.** Menu *Impor HKI & Buku* (`/admin/hki-buku`) menerima file ekspor mentah SINTA, yaitu *Export Book* dan *Export IPR* (boleh beberapa file sekaligus; jenisnya dikenali dari kolom ISBN atau NOMOR_PERMOHONAN). Alurnya unggah, pratinjau tanpa menyimpan, lalu konfirmasi. Tidak ada tabel atau kolom baru: karya disimpan oleh `WorkImportService` yang sama dengan `lentera:import-karya`, dengan identitas `BUKU:<ISBN>` / `HKI:<nomor permohonan>` sehingga mengunggah ulang tidak menggandakan. Seluruh kolom ekspor masuk ke `title`, `external_key`, `authors_text` (AUTHOR/INVENTOR), atau `detail` (kategori, penerbit, kota, halaman, status yang dikenal, pemegang, nomor dan tanggal registrasi, tanggal pengajuan dan diterima, nomor dan tanggal publikasi). Dosen dicari lewat `LecturerNameFinder`: nama dosen yang sudah terdata dicari di dalam teks penulis (nama dua kata atau lebih harus berurutan dan yang lebih panjang menang; nama satu kata hanya cocok bila berdiri sendiri; nama kembar tidak dipakai). Template kosong (`public/templates/template-impor-buku.xlsx` dan `template-impor-hki.xlsx`, berformat sama dengan ekspor SINTA) bisa diunduh dari halaman yang sama. Tautan dosen hanya ditambah, tidak pernah dilepas oleh impor ulang, dan karya yang tidak ada di file hanya dilaporkan (dibatasi pada jenis dan tahun yang sama dengan isi file), tidak dihapus.
- **Statistik publikasi.** Google Scholar mengekspor satu baris per dosen untuk karya yang sama, jadi yang ditampilkan adalah jumlah judul unik; jumlah baris mentah tetap disimpan.
- Semua perintah aman diulang. Nama dosen yang hanya mirip dan tidak pasti dilewati sampai dikonfirmasi dengan `--link=SINTA_ID=ID_PENULIS`. Data yang hilang dari file tidak dihapus, hanya dilaporkan.

File ekspor berisi data pribadi dosen (NIDN dan sejenisnya). Jangan menyimpannya di dalam repo.

## Menjaga kualitas data

Satu tabel `works` menampung semua karya (penelitian, PkM, HKI, buku), tetapi hanya **penelitian dan PkM** yang diperlakukan sebagai karya katalog: tampil di `/lentera`, pencarian, profil dosen, jaringan kolaborasi, dan Riset Match, serta punya halaman detail (scope `Work::catalog()`, `WorkType::hasDetailPage()`). **HKI dan buku** dihitung per dosen dan ditampilkan di *Daftar karya* pada profil dosen MAESTRO (tanpa tautan, karena tidak punya halaman detail dan tidak masuk katalog LENTERA), dan hanya masuk lewat impor SINTA, yaitu perintah `lentera:import-karya` atau halaman admin **Impor HKI & Buku** (`/admin/hki-buku`, lihat poin di bagian impor), bukan lewat form atau impor Excel admin biasa. Penulis disimpan sebagai identitas (`authors`); ia dosen bila punya profil di `lecturer_profiles`. Nama dicocokkan oleh `AuthorResolver`: alias yang sudah dikenal, nama persis (tanpa gelar), lalu dosen yang mirip (urutan terbalik, singkatan, nama tengah dihilangkan, salah ketik kecil). Bila ada lebih dari satu kandidat, nama ditolak dan tidak pernah ditebak.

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
