<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AuthorType;
use App\Models\Concerns\HasAudit;
use App\Support\AuthorName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Identitas satu orang yang menulis karya. Ia dosen bila punya lecturerProfile; data profil
 * (slug, SINTA, metrik, dst.) ada di tabel lecturer_profiles, bukan di sini.
 */
class Author extends Model
{
    use HasAudit;

    protected $fillable = ['name', 'name_key', 'type', 'affiliation', 'orcid'];

    protected function casts(): array
    {
        return [
            'type' => AuthorType::class,
            'created_date' => 'datetime',
            'updated_date' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // name_key selalu mengikuti nama, apa pun jalur penyimpanannya.
        static::saving(function (self $author): void {
            if ($author->isDirty('name') || $author->name_key === null) {
                $author->name_key = AuthorName::normalize((string) $author->name);
            }
        });
    }

    public function lecturerProfile(): HasOne
    {
        return $this->hasOne(LecturerProfile::class);
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(AuthorAlias::class);
    }

    public function works(): BelongsToMany
    {
        return $this->belongsToMany(Work::class, 'work_authors')->withPivot(['position', 'corresponding']);
    }

    /** Nama dengan gelar bila ia dosen, mis. "Dr. Andi Wijaya, M.T."; selain itu nama biasa. */
    public function getFullNameAttribute(): string
    {
        return $this->lecturerProfile?->full_name ?? $this->name;
    }

    /** Inisial untuk avatar, mis. "AW". */
    public function getInitialsAttribute(): string
    {
        $words = array_slice(array_values(array_filter(explode(' ', $this->name))), 0, 2);

        return mb_strtoupper(implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), $words)));
    }
}
