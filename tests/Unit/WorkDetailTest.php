<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\WorkDetail;
use PHPUnit\Framework\TestCase;

class WorkDetailTest extends TestCase
{
    public function test_bagian_tambahan_hki_dibuang_dari_ringkasan(): void
    {
        $detail = 'Hak Cipta · Status: Terbit · Pemegang: X · No. Registrasi: 001 · Tgl Registrasi: 2026-07-04 · Tgl Pengajuan: 2026-07-04 · Tgl Diterima: 2026-07-05 · No. Publikasi: 002 · Tgl Publikasi: 2026-07-06';

        $this->assertSame('Hak Cipta · Status: Terbit · Pemegang: X · No. Registrasi: 001 · Tgl Registrasi: 2026-07-04', WorkDetail::summary($detail));
    }

    public function test_rincian_buku_dan_teks_lain_tidak_berubah(): void
    {
        $buku = 'Buku Referensi · Penerbit: Tahta Media Group · Jawa Tengah · ISBN 9786342621158 · 164 hlm';

        $this->assertSame($buku, WorkDetail::summary($buku));
        $this->assertSame('Skema internal', WorkDetail::summary('Skema internal'));
    }

    public function test_kosong_menjadi_teks_kosong(): void
    {
        $this->assertSame('', WorkDetail::summary(null));
        $this->assertSame('', WorkDetail::summary(''));
    }
}
