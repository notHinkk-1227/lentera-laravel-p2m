<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAudit;
use App\Support\AuthorName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu variasi tulisan nama yang sudah dipastikan milik satu orang. alias_key unik di seluruh tabel. */
class AuthorAlias extends Model
{
    use HasAudit;

    protected $fillable = ['author_id', 'alias', 'alias_key', 'origin'];

    protected static function booted(): void
    {
        static::saving(function (self $alias): void {
            if ($alias->isDirty('alias') || $alias->alias_key === null) {
                $alias->alias_key = AuthorName::normalize((string) $alias->alias);
            }
        });
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }
}
