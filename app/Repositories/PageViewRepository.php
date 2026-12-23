<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\PageViewSubject;
use App\Models\PageView;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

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

    /**
     * Ringkasan kunjungan situs dalam satu query. $today adalah "sekarang" dalam zona waktu statistik
     * situs; bulan berjalan dihitung dari tanggal 1 bulan itu.
     *
     * @return array{today: int, month: int, total: int, since: CarbonInterface|null}
     */
    public function siteSummary(CarbonInterface $today): array
    {
        $row = PageView::query()->toBase()
            ->where('subject_type', PageViewSubject::Site->value)
            ->where('subject_id', PageViewSubject::SITE_ID)
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN view_date = ? THEN views ELSE 0 END), 0) AS today_views, '
                .'COALESCE(SUM(CASE WHEN view_date >= ? THEN views ELSE 0 END), 0) AS month_views, '
                .'COALESCE(SUM(views), 0) AS total_views, MIN(view_date) AS first_date',
                [$today->toDateString(), $today->copy()->startOfMonth()->toDateString()],
            )
            ->first();

        return [
            'today' => (int) ($row->today_views ?? 0),
            'month' => (int) ($row->month_views ?? 0),
            'total' => (int) ($row->total_views ?? 0),
            'since' => empty($row->first_date) ? null : Carbon::parse((string) $row->first_date),
        ];
    }

    /** Query massal tidak memicu event model, jadi updated_date diisi eksplisit (lihat HasAudit). */
    private function bump(PageViewSubject $subject, int $id, string $day): int
    {
        return PageView::query()
            ->where('subject_type', $subject->value)->where('subject_id', $id)->where('view_date', $day)
            ->increment('views', 1, ['updated_date' => now()]);
    }
}
