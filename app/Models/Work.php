<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Region;
use App\Enums\WorkSource;
use App\Enums\WorkStatus;
use App\Enums\WorkType;
use App\Models\Concerns\HasAudit;
use App\Support\TitleKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use InvalidArgumentException;

/**
 * Satu karya (penelitian, PkM, HKI, atau buku). Satu-satunya tabel karya: tidak ada lagi
 * pemisahan "katalog" dan "SINTA".
 *
 * Hanya penelitian dan PkM yang tampil sebagai karya di katalog publik dan punya halaman detail
 * (scope catalog()). HKI dan buku disimpan di sini agar bisa dihitung per dosen, tetapi tidak
 * ditampilkan sebagai karya.
 */
class Work extends Model
{
    use HasAudit;

    /** Kolom yang hanya boleh terisi pada karya PkM. */
    public const PKM_ONLY = ['region', 'partner', 'source_work_id', 'roadmap_note', 'relevance_score', 'relevance_category'];

    protected $fillable = [
        'type', 'title', 'abstract', 'authors_text', 'year', 'status', 'published_at', 'study_program_id',
        'venue', 'venue_classification', 'doi', 'download_url', 'scopus_url', 'scholar_url', 'sinta_url', 'cover_url',
        'roadmap_topic_id', 'region', 'partner', 'source_work_id', 'roadmap_note', 'relevance_score', 'relevance_category',
        'detail', 'source', 'external_key',
    ];

    protected function casts(): array
    {
        return [
            'type' => WorkType::class,
            'status' => WorkStatus::class,
            'source' => WorkSource::class,
            'region' => Region::class,
            'year' => 'integer',
            'study_program_id' => 'integer',
            'roadmap_topic_id' => 'integer',
            'source_work_id' => 'integer',
            'relevance_score' => 'integer',
            'download_count' => 'integer',
            'published_at' => 'datetime',
            'created_date' => 'datetime',
            'updated_date' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $work): void {
            // Kunci duplikat selalu mengikuti judul, apa pun jalur penyimpanannya.
            if ($work->isDirty('title') || $work->title_hash === null) {
                $work->title_hash = TitleKey::hash((string) $work->title);
            }

            // Aturan yang di SQL Server dijaga CHECK constraint; di SQLite (dev/tes) dijaga di sini.
            $type = $work->type instanceof WorkType ? $work->type : WorkType::tryFrom((string) $work->type);
            if ($type !== WorkType::Pkm) {
                foreach (self::PKM_ONLY as $column) {
                    if ($work->getAttribute($column) !== null) {
                        throw new InvalidArgumentException("Kolom {$column} hanya boleh terisi pada karya PkM.");
                    }
                }
            }
            if ($work->exists && $work->source_work_id !== null && (int) $work->source_work_id === (int) $work->getKey()) {
                throw new InvalidArgumentException('Karya tidak boleh menjadi riset sumber bagi dirinya sendiri.');
            }
        });
    }

    /** Jenis karya yang punya halaman rincian dan masuk katalog (lihat WorkType::hasDetailPage). */
    public const CATALOG_TYPES = ['RESEARCH', 'PKM'];

    /** Syarat sebuah karya boleh tampil publik: berstatus terbit. */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('works.status', WorkStatus::Published->value);
    }

<<<<<<< HEAD
    /** Karya terbit yang masuk katalog LENTERA (penelitian dan PkM); HKI dan buku tidak. */
    public function scopeCatalog(Builder $query): Builder
    {
        return $query->published()->whereIn('works.type', self::CATALOG_TYPES);
=======
    /** Karya yang tampil di katalog dan punya halaman detail: penelitian dan PkM, bukan HKI atau buku. */
    public function scopeCatalog(Builder $query): Builder
    {
        return $query->whereIn('works.type', WorkType::catalogValues());
>>>>>>> c99af6e9db0da06727ab7edb3b881f599c8e753d
    }

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class);
    }

    /** Fakultas diturunkan dari prodi; tidak disimpan di karya. */
    public function faculty(): HasOneThrough
    {
        return $this->hasOneThrough(Faculty::class, StudyProgram::class, 'id', 'id', 'study_program_id', 'faculty_id');
    }

    public function roadmapTopic(): BelongsTo
    {
        return $this->belongsTo(RoadmapTopic::class);
    }

    /** Penulis berurut sesuai posisi. */
    public function authors(): BelongsToMany
    {
        return $this->belongsToMany(Author::class, 'work_authors')
            ->withPivot(['position', 'corresponding'])
            ->orderBy('work_authors.position');
    }

    public function sdgs(): BelongsToMany
    {
        return $this->belongsToMany(Sdg::class, 'work_sdgs', 'work_id', 'sdg_number')
            ->orderBy('sdgs.number');
    }

    public function keywords(): HasMany
    {
        return $this->hasMany(WorkKeyword::class);
    }

    public function themes(): BelongsToMany
    {
        return $this->belongsToMany(ResearchTheme::class, 'work_research_theme');
    }

    public function pkmFocusAreas(): BelongsToMany
    {
        return $this->belongsToMany(PkmFocusArea::class, 'work_pkm_focus_area');
    }

    public function sourceWork(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_work_id');
    }

    public function pkmFollowUps(): HasMany
    {
        return $this->hasMany(self::class, 'source_work_id');
    }
}
