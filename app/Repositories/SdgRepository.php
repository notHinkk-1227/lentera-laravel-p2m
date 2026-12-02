<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Sdg;
use Illuminate\Database\Eloquent\Collection;

class SdgRepository
{
    public function getAll(): Collection
    {
        return Sdg::query()->orderBy('number')->get();
    }

    /** Semua SDG beserta jumlah karya terbitnya, untuk grid di beranda. */
    public function getAllWithPublishedCounts(): Collection
    {
        return Sdg::query()->withCount(['works' => fn ($query) => $query->published()->catalog()])->orderBy('number')->get();
    }

    /** @param  array<int, int>  $numbers */
    public function countExisting(array $numbers): int
    {
        return Sdg::query()->whereIn('number', array_unique($numbers))->count();
    }
}
