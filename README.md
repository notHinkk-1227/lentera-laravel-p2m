# LENTERA

Katalog karya penelitian dan pengabdian kepada masyarakat (PkM) Universitas Widyatama. Pengunjung bisa mencari dan membuka karya tanpa login. Admin Biro P2M mengelola semua datanya sendiri lewat panel admin, tanpa perantara pengembang. LENTERA tidak menyimpan berkas karya, hanya menaut ke situs asalnya.

Dibangun dengan Laravel 13 dan Bootstrap. Aset tampilan ada langsung di `public/`, jadi tidak perlu Node.js atau proses build.

## Isi situs

**Publik (tanpa login)**

- **Beranda**: pintu masuk ke LENTERA dan MAESTRO. Kotak cari di beranda punya dua tombol: *Cari karya* (ke LENTERA) dan *Cari dosen* (ke MAESTRO).
- **LENTERA** (Layanan Eksplorasi Penelitian, Teknologi & Pengabdian) di `/lentera`: daftar karya penelitian dan PkM beserta halaman rincian tiap karya. Pencarian karya ada di sini: kata kunci (judul, penulis), lalu filter jenis, tahun, fakultas, prodi, SDG, dan topik roadmap.
- **MAESTRO** (Mapping Academic Expertise, Scholar Track-record & Research Output) di `/maestro`: direktori dan profil dosen dari data SINTA, berisi statistik indeks, karya, dan jaringan kolaborasi. Pencarian dosen (nama, program studi) ada di sini.
- **Riset Match** di `/riset-match`: pilih topik atau kata kunci, lalu lihat dosen yang cocok diajak berkolaborasi.
- Pilihan palet warna dan tema terang atau gelap.

Tidak ada menu Pencarian terpisah: setiap bagian mencari di dalam dirinya sendiri. Tautan lama `/search` dialihkan ke LENTERA beserta filternya.

**Panel admin** di `/admin` (khusus admin Biro P2M)

- **Dasbor**: ringkasan jumlah data, karya terbaru, jalan pintas tambah data, dan kelengkapan profil dosen.
- **Karya**, **Buku & HKI**, **Statistik publikasi**: tambah, ubah, hapus, dan impor massal.
- **Penulis**: identitas dosen, ID SINTA, Scopus, dan Google Scholar, bio, foto, serta statistik indeks.
- **Fakultas** dan **Program studi**: data master.
- **Impor massal**: satu tab per jenis data (lihat bagian Mengisi data).

## Kebutuhan

- PHP 8.3 atau lebih baru, dengan ekstensi `zip` untuk membaca file `.xlsx`
- Composer
- SQL Server (ekstensi `pdo_sqlsrv`) atau SQLite (ekstensi `pdo_sqlite`)

Untuk menjalankan lewat Docker, kebutuhannya hanya Docker dan Docker Compose (lihat bagian berikut).

## Memasang untuk pengembangan

```sh
composer setup
php artisan db:seed
composer dev
```

`composer setup` memasang dependensi, membuat `.env`, membuat kunci aplikasi, dan menjalankan migrasi. Aplikasi lalu berjalan di alamat yang ditampilkan `composer dev`.

`.env.example` memakai SQLite. Untuk SQL Server, atur `DB_CONNECTION=sqlsrv` beserta kolom `DB_*` lainnya di `.env` sebelum menjalankan migrasi.

`db:seed` mengisi fakultas, prodi, SDG, dan roadmap. Di lingkungan `local` dan `testing`, perintah ini juga membuat akun admin dan karya contoh; akunnya tertulis di `database/seeders/DemoSeeder.php`. Di production, akun admin perlu dibuat sendiri. Jangan menjalankan `db:seed` dengan `APP_ENV=local` pada database yang berisi data asli, karena akun demo dengan kata sandi publik akan dibuat lagi.

LENTERA tidak punya reset kata sandi lewat email. Untuk mengganti kata sandi admin:

```sh
php artisan lentera:ganti-password email@admin
```

## Menjalankan dengan Docker

Production memakai Docker Compose: SQL Server, penyiapan database otomatis, dan aplikasi (Apache + PHP 8.3). Langkah lengkap, pemecahan masalah, dan cara memakai SQL Server sendiri ada di [`DEPLOY.md`](DEPLOY.md). Ringkasnya:

```sh
cp .env.docker.example .env        # lalu isi DB_PASSWORD dan nilai lain
docker compose build
docker compose run --rm --no-deps app php artisan key:generate --show   # salin hasilnya ke APP_KEY di .env
docker compose up -d
```

Aplikasi berjalan di `http://localhost:8080` (atau sesuai `APP_PORT`). Setiap container start, migrasi yang belum pernah jalan dieksekusi otomatis dan cache data dibersihkan; database tidak pernah dibangun ulang (lihat "Memperbarui ke versi baru" di `DEPLOY.md`).

Kode dibakukan ke dalam image, jadi setelah mengganti kode jalankan `docker compose up -d --build`. Data tersimpan di dua volume: `lentera_sqldata` (database) dan `lentera_storage` (sesi, log, file sementara impor, dan foto dosen unggahan). Keduanya perlu di-backup, dan `docker compose down -v` menghapus semuanya.

## Mengisi data

Semua data bisa diisi dengan dua cara, tanpa perantara pengembang:

- **Input manual** untuk beberapa data: formulir tersendiri di panel admin.
- **Impor massal** untuk banyak data sekaligus: menu **Impor massal**, satu tab per jenis. Unduh template, isi, unggah, periksa pratinjau tiap baris, lalu konfirmasi. **Tidak ada yang disimpan sebelum konfirmasi.** Baris bermasalah atau duplikat dilewati dan dilaporkan; baris yang valid tetap masuk.

| Data | Input manual | Impor massal | Perintah terminal |
|---|---|---|---|
| Karya (penelitian, PkM) | Karya, Tambah | Template karya (`.xlsx` atau `.csv`) | - |
| Buku & HKI | Buku & HKI, Tambah | Template Buku & HKI | `lentera:import-karya` |
| Dosen | Penulis, Tambah | Format ekspor SINTA (`.xlsx`) | `lentera:import-dosen` |
| Statistik publikasi | Statistik publikasi, Tambah | File ekspor SINTA, boleh banyak file | `lentera:import-statistik` |
| ID Google Scholar | Formulir dosen | CSV `sinta_id`, `gs_url_atau_id` | `lentera:import-scholar` |

Hal yang perlu diperhatikan:

- **Urutan impor dari kosong**: dosen lebih dulu, baru buku & HKI dan ID Scholar. Kalau dosen belum ada, penulis buku dibuat sebagai dosen tanpa profil, dan baris Scholar ditandai bermasalah.
- **Batas impor lewat web**: file maksimal 5 MB (karya dan Scholar) atau 10 MB (lainnya), statistik sampai 20 file sekaligus, dan satu proses dibatasi 300 detik. Untuk file yang jauh lebih besar, pakai perintah terminal.
- **Nama dosen yang mirip** tidak digabung otomatis. Pratinjau impor dosen menampilkan kotak centang "Orangnya sama"; baris yang tidak dicentang dilewati.
- **Buku dan HKI manual**: nama dosen penulis harus sudah ada di menu Penulis dan ditulis persis, supaya tidak terbentuk penulis ganda.
- **Dosen manual**: profil baru tersembunyi sampai diaktifkan lewat menu Ubah. Statistik indeks yang diisi manual ditimpa impor SINTA berikutnya bila dosen punya ID SINTA.
- **Foto dosen** (JPG, PNG, atau WEBP, maksimal 2 MB) disimpan di `storage` dan disajikan lewat `/foto-dosen/...`. Foto yang berasal dari impor SINTA (berkas di `public/`) tidak pernah dihapus oleh fitur ini, walaupun admin menggantinya atau memilih hapus foto.
- **Belum bisa diubah admin**: SDG, roadmap, dan akun admin. Ketiganya diisi seeder (`php artisan db:seed`) atau perintah terminal.

File ekspor berisi data pribadi dosen (NIDN dan sejenisnya). NIDN, NUPTK, dan NRK tidak pernah dibaca. Jangan menyimpan file ekspor di dalam repo.

## Memperbarui data SINTA lewat terminal

Alternatif untuk impor besar atau terjadwal. Urutan: dosen lebih dulu, lalu karya, lalu angka publikasi. Tanpa `--apply`, perintah hanya menampilkan rencana dan tidak menyimpan apa pun.

```sh
# 1. Dosen: Excel ekspor SINTA yang sudah dirapikan (atau export-lecturers.json)
php artisan lentera:import-dosen "Data Dosen.xlsx" --sertakan-tidak-masuk-daftar --apply

# 2. Karya: Excel "Data BUKU & HKI" (atau export-works.json dari SINTA)
php artisan lentera:import-karya "Data BUKU & HKI.xlsx" --apply

# 3. Angka publikasi universitas per tahun (folder berisi export_scopus/google/wos_publication_TAHUN_*.xlsx, boleh berlapis)
php artisan lentera:import-statistik "Rekap Data Maestro" --apply

# 4. Tautan profil Google Scholar dosen: CSV dengan kolom sinta_id dan gs_url_atau_id (ID atau URL profil)
php artisan lentera:import-scholar gs_ids.csv --apply
```

Di Docker, awali dengan `docker compose exec app` dan salin file ke container lebih dulu (`docker compose cp`). Panduannya ada di `DEPLOY.md`.

`lentera:import-scholar` mencocokkan dosen lewat ID SINTA dan menyimpan ID Scholar-nya (`lecturer_profiles.scholar_id`, unik di database). Baris kosong, ID tidak valid, dosen tidak ditemukan, atau ID yang sudah dipakai dosen lain dilewati dan dilaporkan; ID yang akan diganti ditampilkan sebelum disimpan. Di profil dosen, kartu Scopus dan Google Scholar berada di atas empat kartu jumlah karya. Kartu Google Scholar memuat tombol ke profil Scholar dosen. Tautan Scopus disusun dari `scopus_author_id`, yang belum punya impor tetapi bisa diisi lewat formulir dosen.

Catatan data:

- **Dosen.** Sheet `Export Authors` adalah daftar resmi dan tampil publik. Sheet `Tidak Masuk Daftar` (opsi `--sertakan-tidak-masuk-daftar`) dimasukkan sebagai profil **tersembunyi**, supaya karya yang menyebut mereka tetap tersambung. Nama diambil dari `NAMA LENGKAP` tanpa gelar.
- **Prodi.** Nama prodi dari SINTA diterjemahkan lewat tabel `study_program_aliases` (diisi `StudyProgramAliasSeeder`). Kalau ada nama baru, tambahkan sebagai baris alias; kode tidak perlu diubah.
- **Buku dan HKI.** Dosen ditautkan lewat nama (urutan terbalik, singkatan, dan salah ketik kecil dikenali). Karya yang tidak punya dosen terdata tetap masuk, dengan daftar penulis asli di kolom `authors_text`. Identitas HKI/buku adalah nomornya (`external_key`), bukan judul: dua HKI berjudul sama pada tahun sama adalah dua karya.
- **Statistik publikasi.** Google Scholar mengekspor satu baris per dosen untuk karya yang sama, jadi yang ditampilkan adalah jumlah judul unik; jumlah baris mentah tetap disimpan.
- Semua perintah aman diulang. Nama dosen yang hanya mirip dan tidak pasti dilewati sampai dikonfirmasi dengan `--link=SINTA_ID=ID_PENULIS`. Data yang hilang dari file tidak dihapus, hanya dilaporkan.

## Apa yang tampil di mana

- **LENTERA (termasuk pencarian karyanya), beranda, dan halaman rincian karya**: hanya penelitian dan PkM.
- **HKI dan buku**: tampil di profil MAESTRO, baik sebagai jumlah (empat kartu statistik: Penelitian, PkM, HKI, Buku) maupun di daftar karya dosen, lengkap dengan keterangan dan rekan penulisnya, tanpa tautan. Keduanya tidak masuk katalog LENTERA, tidak membentuk jaringan kolaborasi, tidak ikut Riset Match dan perkiraan SDG, dan tidak punya halaman rincian. Admin mengelolanya di menu **Buku & HKI** (manual atau impor).
- **Statistik publikasi universitas**: baris berkategori `ALL` (total per sumber dan tahun) yang tampil di MAESTRO.
- **Profil dosen**: hanya dosen yang diaktifkan tampilannya. Bio dan foto tampil bila terisi; tanpa foto, avatar memakai inisial.
- **Panel admin**: mengelola penelitian dan PkM di menu Karya, serta buku dan HKI di menu tersendiri.

## Menjaga kualitas data

Satu tabel `works` menampung semua karya (penelitian, PkM, HKI, buku). Penulis disimpan sebagai identitas (`authors`); ia dosen bila punya profil di `lecturer_profiles`. Nama dicocokkan oleh `AuthorResolver`: alias yang sudah dikenal, nama persis (tanpa gelar), lalu dosen yang mirip (urutan terbalik, singkatan, nama tengah dihilangkan, salah ketik kecil). Bila ada lebih dari satu kandidat, nama ditolak dan tidak pernah ditebak.

```sh
php artisan lentera:audit-data               # laporkan penulis hantu, karya tanpa penulis/prodi, nama kembar
php artisan lentera:audit-data --perbaiki    # gabungkan penulis hantu yang kandidat dosennya tunggal
php artisan lentera:gabung-penulis ID_LAMA ID_TETAP
```

Duplikat dicegah di database: unique (jenis, tahun, judul ternormalisasi), DOI, kunci SINTA, ID Scholar, posisi penulis, satu penulis korespondensi per karya, dan alias nama.

## Pengembangan

```sh
php artisan test --compact
vendor/bin/pint --dirty
```

Test memakai SQLite in-memory, jadi tidak menyentuh database di `.env`. Produksi memakai SQL Server, jadi setelah perubahan yang menyentuh query, coba juga di lingkungan Docker.

Alur kode: controller di `app/Http/Controllers` memanggil service di `app/Services` untuk aturan bisnis, dan semua akses database lewat `app/Repositories`. Impor massal dari panel admin dipusatkan di `DataImportService`, yang memakai service impor yang sama dengan perintah terminal.

Tampilan panel admin memakai `public/css/admin.css` dan komponen `x-admin.page-header`, `x-admin.empty-state`, serta `x-admin.tag` (di `resources/views/components/admin`). Warnanya mengikuti token palet situs publik, sehingga ikut berubah saat palet atau tema diganti.
