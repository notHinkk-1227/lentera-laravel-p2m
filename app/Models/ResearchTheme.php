<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ResearchTheme extends Model
{
    use HasAudit;

    protected $fillable = ['slug', 'name'];

    public function streams(): BelongsToMany
    {
        return $this->belongsToMany(ResearchStream::class, 'research_stream_theme');
    }

    public function works(): BelongsToMany
    {
        return $this->belongsToMany(Work::class, 'work_research_theme');
    }
}
