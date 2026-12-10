<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

/**
 * Data khusus dosen untuk satu Author: slug halaman publik, ID SINTA/Scopus, prodi, dan metrik.
 * Kunci utamanya author_id; $profile->id sama dengan id penulisnya supaya kode yang memperlakukan
 * dosen sebagai "penulis" tetap konsisten.
 */
class LecturerProfile extends Model
{
    use HasAudit;

    protected $primaryKey = 'author_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'author_id', 'slug', 'study_program_id', 'sinta_id', 'nidn', 'scopus_author_id', 'scholar_id',
        'title_prefix', 'title_suffix', 'academic_rank', 'education', 'photo_url', 'bio', 'is_public',
        'sinta_score_overall', 'sinta_score_3yr', 'scopus_docs', 'scopus_citations', 'scopus_h_index',
        'gs_docs', 'gs_citations', 'gs_h_index', 'wos_docs', 'wos_citations', 'wos_h_index', 'garuda_docs', 'metrics_synced_at',
    ];

    /** NIDN tidak pernah ikut ke JSON/array. */
    protected $hidden = ['nidn'];

    protected function casts(): array
    {
        return [
            'author_id' => 'integer',
            'study_program_id' => 'integer',
            'is_public' => 'boolean',
            'sinta_score_overall' => 'float',
            'sinta_score_3yr' => 'float',
            'scopus_docs' => 'integer',
            'scopus_citations' => 'integer',
            'scopus_h_index' => 'integer',
            'gs_docs' => 'integer',
            'gs_citations' => 'integer',
            'gs_h_index' => 'integer',
            'wos_docs' => 'integer',
            'wos_citations' => 'integer',
            'wos_h_index' => 'integer',
            'garuda_docs' => 'integer',
            'metrics_synced_at' => 'datetime',
            'created_date' => 'datetime',
            'updated_date' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class);
    }

    public function faculty(): HasOneThrough
    {
        return $this->hasOneThrough(Faculty::class, StudyProgram::class, 'id', 'id', 'study_program_id', 'faculty_id');
    }

    /** Karya dosen ini (lewat penulisnya). */
    public function works(): BelongsToMany
    {
        return $this->belongsToMany(Work::class, 'work_authors', 'author_id', 'work_id', 'author_id');
    }

    public function getIdAttribute(): int
    {
        return (int) $this->getAttribute('author_id');
    }

    public function getNameAttribute(): string
    {
        return (string) $this->author?->name;
    }

    /** Tautan profil Google Scholar, disusun dari scholar_id; null bila belum terisi. */
    public function getScholarUrlAttribute(): ?string
    {
        return filled($this->scholar_id)
            ? 'https://scholar.google.com/citations?user='.rawurlencode((string) $this->scholar_id).'&hl=id'
            : null;
    }

    /** Tautan profil Scopus, disusun dari scopus_author_id; null bila belum terisi. */
    public function getScopusUrlAttribute(): ?string
    {
        return filled($this->scopus_author_id)
            ? 'https://www.scopus.com/authid/detail.uri?authorId='.rawurlencode((string) $this->scopus_author_id)
            : null;
    }

    /** Tab Scopus di profil SINTA dosen, disusun dari sinta_id; null bila belum terisi. */
    public function getSintaScopusUrlAttribute(): ?string
    {
        return filled($this->sinta_id)
            ? 'https://sinta.kemdiktisaintek.go.id/authors/profile/'.rawurlencode((string) $this->sinta_id).'/?view=scopus'
            : null;
    }

    public function getInitialsAttribute(): string
    {
        return (string) $this->author?->initials;
    }

    /** Nama dengan gelar depan dan belakang, mis. "Dr. Andi Wijaya, M.T.". */
    public function getFullNameAttribute(): string
    {
        $name = trim(($this->title_prefix ? $this->title_prefix.' ' : '').$this->name);

        return $this->title_suffix ? $name.', '.$this->title_suffix : $name;
    }
}
