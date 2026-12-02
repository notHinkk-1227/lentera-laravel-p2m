<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PkmFocusArea extends Model
{
    use HasAudit;

    protected $fillable = ['slug', 'name'];

    public function works(): BelongsToMany
    {
        return $this->belongsToMany(Work::class, 'work_pkm_focus_area');
    }
}
