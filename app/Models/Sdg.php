<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Sdg extends Model
{
    use HasAudit;

    protected $primaryKey = 'number';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = ['number', 'name', 'short_name'];

    protected function casts(): array
    {
        return ['created_date' => 'datetime', 'updated_date' => 'datetime'];
    }

    public function works(): BelongsToMany
    {
        return $this->belongsToMany(Work::class, 'work_sdgs', 'sdg_number', 'work_id');
    }
}
