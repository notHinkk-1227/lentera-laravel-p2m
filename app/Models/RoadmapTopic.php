<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkType;
use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RoadmapTopic extends Model
{
    use HasAudit;

    protected $fillable = ['slug', 'type', 'year', 'code', 'title', 'research_stream_id'];

    protected function casts(): array
    {
        return ['type' => WorkType::class];
    }

    public function stream(): BelongsTo
    {
        return $this->belongsTo(ResearchStream::class, 'research_stream_id');
    }

    public function roadmapYear(): BelongsTo
    {
        return $this->belongsTo(RoadmapYear::class, 'year', 'year');
    }

    public function works(): HasMany
    {
        return $this->hasMany(Work::class);
    }
}
