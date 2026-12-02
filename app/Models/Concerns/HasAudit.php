<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Memetakan timestamp Eloquent ke kolom audit BTI DEV dan mengisi created_by / updated_by
 * dari pengguna yang sedang login.
 *
 * Catatan: query massal (`->update()`, `->increment()`) tidak memicu event model, jadi
 * repository yang memakainya harus mengisi `updated_date` / `updated_by` sendiri.
 */
trait HasAudit
{
    public static function bootHasAudit(): void
    {
        static::creating(function (Model $model): void {
            $userId = Auth::id();
            $model->setAttribute('created_by', $model->getAttribute('created_by') ?? $userId);
            $model->setAttribute('updated_by', $model->getAttribute('updated_by') ?? $userId);
        });

        static::updating(function (Model $model): void {
            $userId = Auth::id();
            if ($userId !== null) {
                $model->setAttribute('updated_by', $userId);
            }
        });
    }

    public function getCreatedAtColumn(): string
    {
        return 'created_date';
    }

    public function getUpdatedAtColumn(): string
    {
        return 'updated_date';
    }
}
