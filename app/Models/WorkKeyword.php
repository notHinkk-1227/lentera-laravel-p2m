<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkKeyword extends Model
{
    use HasAudit;

    protected $fillable = ['work_id', 'keyword'];

    public function work(): BelongsTo
    {
        return $this->belongsTo(Work::class);
    }
}
