<?php

declare(strict_types=1);

namespace App\Enums;

/** Jenis data yang bisa diimpor admin lewat halaman impor massal. Nilainya dipakai di URL dan sesi. */
enum ImportKind: string
{
    case Karya = 'karya';
    case BukuHki = 'buku-hki';
    case Dosen = 'dosen';
    case Statistik = 'statistik';
    case Scholar = 'scholar';
    case Foto = 'foto';

    public function label(): string
    {
        return match ($this) {
            self::Karya => 'Karya (Penelitian & PkM)',
            self::BukuHki => 'Buku & HKI',
            self::Dosen => 'Dosen (SINTA)',
            self::Statistik => 'Statistik publikasi',
            self::Scholar => 'ID Google Scholar',
            self::Foto => 'Foto dosen',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Karya => 'Karya',
            self::BukuHki => 'Buku & HKI',
            self::Dosen => 'Dosen',
            self::Statistik => 'Statistik',
            self::Scholar => 'ID Scholar',
            self::Foto => 'Foto dosen',
        };
    }

    /** Nama ikon Bootstrap Icons untuk tab dan kartu. */
    public function icon(): string
    {
        return match ($this) {
            self::Karya => 'journal-text',
            self::BukuHki => 'book',
            self::Dosen => 'person-badge',
            self::Statistik => 'bar-chart',
            self::Scholar => 'mortarboard',
            self::Foto => 'person-bounding-box',
        };
    }

    /** Satuan data untuk kalimat hasil, mis. "12 dosen berhasil diimpor". */
    public function unit(): string
    {
        return match ($this) {
            self::Karya => 'karya',
            self::BukuHki => 'karya',
            self::Dosen => 'dosen',
            self::Statistik => 'baris statistik',
            self::Scholar => 'ID Scholar',
            self::Foto => 'foto',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Karya => 'Penelitian dan pengabdian kepada masyarakat. Satu baris per karya, langsung tampil di situs publik.',
            self::BukuHki => 'Buku dan HKI beserta dosen penulisnya. Yang tampil di profil dosen (MAESTRO) hanya jumlahnya, bukan judulnya.',
            self::Dosen => 'Profil dosen dari ekspor SINTA: identitas, prodi, dan statistik indeks. Aman diulang untuk memperbarui data.',
            self::Statistik => 'Angka publikasi universitas per sumber dan tahun, dihitung dari file ekspor publikasi SINTA.',
            self::Scholar => 'ID profil Google Scholar dosen, dicocokkan lewat ID SINTA.',
            self::Foto => 'Foto profil banyak dosen sekaligus dalam satu file ZIP, dicocokkan lewat nama file (ID SINTA). Foto otomatis dipotong persegi dengan wajah di tengah.',
        };
    }

    /** @return array<int, string> */
    public function extensions(): array
    {
        return match ($this) {
            self::Karya => ['xlsx', 'csv'],
            self::Scholar => ['csv'],
            self::Foto => ['zip'],
            default => ['xlsx'],
        };
    }

    /** Statistik berasal dari beberapa file ekspor sekaligus (satu per sumber per tahun). */
    public function acceptsMultipleFiles(): bool
    {
        return $this === self::Statistik;
    }

    public function maxKilobytes(): int
    {
        return match ($this) {
            self::Karya, self::Scholar => 5120,
            self::Foto => 40960,
            default => 10240,
        };
    }

    /** Nama file template di public/templates; null bila memakai file ekspor SINTA apa adanya. */
    public function templateFile(): ?string
    {
        return match ($this) {
            self::Karya => 'template-data-karya.xlsx',
            self::BukuHki => 'template-buku-hki.xlsx',
            self::Dosen => 'template-dosen.xlsx',
            self::Scholar => 'template-scholar.csv',
            self::Statistik, self::Foto => null,
        };
    }

    public function templateDownloadName(): ?string
    {
        return match ($this) {
            self::Karya => 'template-data-karya-lentera.xlsx',
            self::BukuHki => 'template-buku-hki-lentera.xlsx',
            self::Dosen => 'template-dosen-lentera.xlsx',
            self::Scholar => 'template-scholar-lentera.csv',
            self::Statistik, self::Foto => null,
        };
    }

    /** Langkah pertama di panduan "Cara kerja". */
    public function preparationStep(): string
    {
        return match ($this) {
            self::Statistik => 'Siapkan file ekspor SINTA.',
            self::Foto => 'Beri nama tiap foto dengan ID SINTA dosennya, lalu jadikan satu file ZIP.',
            default => 'Unduh template dan isi datanya.',
        };
    }

    /** Nama route formulir input manual untuk jenis data ini. */
    public function manualRoute(): string
    {
        return match ($this) {
            self::Karya => 'admin.articles.create',
            self::BukuHki => 'admin.book-hki.create',
            self::Dosen => 'admin.authors.create',
            self::Statistik => 'admin.publication-stats.create',
            self::Scholar, self::Foto => 'admin.authors.index',
        };
    }

    public function manualLabel(): string
    {
        return match ($this) {
            self::Karya => 'Tambah satu karya',
            self::BukuHki => 'Tambah satu buku atau HKI',
            self::Dosen => 'Tambah satu dosen',
            self::Statistik => 'Tambah satu baris statistik',
            self::Scholar => 'Isi dari data dosen (ubah dosen)',
            self::Foto => 'Unggah satu per satu (ubah dosen)',
        };
    }

    /** Route halaman yang menampilkan hasil impor jenis ini. */
    public function resultRoute(): string
    {
        return match ($this) {
            self::Karya => 'admin.articles.index',
            self::BukuHki => 'admin.book-hki.index',
            self::Dosen, self::Scholar, self::Foto => 'admin.authors.index',
            self::Statistik => 'admin.publication-stats.index',
        };
    }
}
