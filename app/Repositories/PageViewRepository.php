<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\PageViewSubject;
use App\Models\PageView;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;

/** Pintu akses tabel page_views: mencatat kunjungan harian dan menjumlahkannya. */
class PageViewRepository
{
    /** Tambah satu kunjungan pada hari ini (atau $date) untuk satu halaman. */
    public function increment(PageViewSubject $subject, int $id, ?CarbonInterface $date = null): void
    {
        $day = ($date ?? now())->toDateString();

        if ($this->bump($subject, $id, $day) > 0) {
            return;
        }

        try {
            PageView::create([
                'subject_type' => $subject->value, 'subject_id' => $id, 'view_date' => $day, 'views' => 1,
            ]);
        } catch (QueryException) {
            // Balapan: request lain baru saja membuat baris hari ini (unique index menolak yang kedua).
            $this->bump($subject, $id, $day);
        }
    }

    /** Total kunjungan satu halaman; $since null berarti sepanjang waktu. */
    public function total(PageViewSubject $subject, int $id, ?CarbonInterface $since = null): int
    {
        return (int) PageView::query()
            ->where('subject_type', $subject->value)->where('subject_id', $id)
            ->when($since !== null, fn ($query) => $query->where('view_date', '>=', $since->toDateString()))
            ->sum('views');
    }

    /** Query massal tidak memicu event model, jadi updated_date diisi eksplisit (lihat HasAudit). */
    private function bump(PageViewSubject $subject, int $id, string $day): int
    {
        return PageView::query()
            ->where('subject_type', $subject->value)->where('subject_id', $id)->where('view_date', $day)
            ->increment('views', 1, ['updated_date' => now()]);
    }
}
