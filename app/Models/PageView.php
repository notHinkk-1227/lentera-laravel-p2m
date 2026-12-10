<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PageViewSubject;
use App\Models\Concerns\HasAudit;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Jumlah kunjungan satu halaman pada satu hari.
 *
 * view_date sengaja tidak di-cast ke tanggal: nilainya selalu string Y-m-d supaya perbandingan
 * kesamaan dan unique index berperilaku sama di SQLite dan SQL Server.
 */
class PageView extends Model
{
    use HasAudit;

    protected $fillable = ['subject_type', 'subject_id', 'view_date', 'views'];

    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
            'views' => 'integer',
            'created_date' => 'datetime',
            'updated_date' => 'datetime',
        ];
    }

    /**
     * Subquery total kunjungan per subject_id (kolom subject_id dan total_views), dipakai
     * joinSub oleh repository untuk mengurutkan karya atau dosen menurut kunjungan.
     * $since null berarti sepanjang waktu.
     */
    public static function totals(PageViewSubject $subject, ?CarbonInterface $since = null): QueryBuilder
    {
        return DB::table('page_views')
            ->select('subject_id')
            ->selectRaw('SUM(views) AS total_views')
            ->where('subject_type', $subject->value)
            ->when($since !== null, fn (QueryBuilder $query) => $query->where('view_date', '>=', $since->toDateString()))
            ->groupBy('subject_id');
    }

    /** Hapus semua catatan kunjungan satu karya atau dosen (dipanggil saat datanya dihapus). */
    public static function forgetSubject(PageViewSubject $subject, int|string $id): void
    {
        static::query()->where('subject_type', $subject->value)->where('subject_id', $id)->delete();
    }
}
