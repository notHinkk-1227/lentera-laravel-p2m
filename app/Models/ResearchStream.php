<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ResearchStream extends Model
{
    use HasAudit;

    protected $fillable = ['slug', 'name'];

    public function themes(): BelongsToMany
    {
        return $this->belongsToMany(ResearchTheme::class, 'research_stream_theme');
    }

    public function topics(): HasMany
    {
        return $this->hasMany(RoadmapTopic::class);
    }
}
