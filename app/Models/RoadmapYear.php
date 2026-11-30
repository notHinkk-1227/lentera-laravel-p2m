<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RoadmapYear extends Model
{
    use HasAudit;

    protected $primaryKey = 'year';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = ['year', 'pkm_theme'];

    public function topics(): HasMany
    {
        return $this->hasMany(RoadmapTopic::class, 'year', 'year');
    }
}
