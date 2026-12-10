<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudyProgram extends Model
{
    use HasAudit;

    protected $fillable = ['faculty_id', 'name'];

    protected function casts(): array
    {
        return ['faculty_id' => 'integer', 'created_date' => 'datetime', 'updated_date' => 'datetime'];
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function works(): HasMany
    {
        return $this->hasMany(Work::class);
    }

    public function lecturers(): HasMany
    {
        return $this->hasMany(LecturerProfile::class);
    }
}
