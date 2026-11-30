<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Faculty extends Model
{
    use HasAudit;

    protected $fillable = ['name', 'code'];

    protected function casts(): array
    {
        return ['created_date' => 'datetime', 'updated_date' => 'datetime'];
    }

    public function studyPrograms(): HasMany
    {
        return $this->hasMany(StudyProgram::class);
    }

    public function lecturers(): HasManyThrough
    {
        return $this->hasManyThrough(LecturerProfile::class, StudyProgram::class);
    }

    public function works(): HasManyThrough
    {
        return $this->hasManyThrough(Work::class, StudyProgram::class);
    }
}
