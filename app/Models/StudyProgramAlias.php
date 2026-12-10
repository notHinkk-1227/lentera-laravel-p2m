<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Penulisan lain nama prodi yang menunjuk ke satu prodi master. alias_key unik. */
class StudyProgramAlias extends Model
{
    use HasAudit;

    protected $fillable = ['study_program_id', 'alias', 'alias_key'];

    protected static function booted(): void
    {
        static::saving(function (self $alias): void {
            if ($alias->isDirty('alias') || $alias->alias_key === null) {
                $alias->alias_key = self::keyOf((string) $alias->alias);
            }
        });
    }

    /** Huruf kecil dan spasi dirapatkan, supaya "S1  Manajemen" dan "s1 manajemen" sama. */
    public static function keyOf(string $name): string
    {
        return Str::lower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class);
    }
}
