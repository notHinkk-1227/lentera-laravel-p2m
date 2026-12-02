<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\WorkType;
use App\Models\PkmFocusArea;
use App\Models\ResearchStream;
use App\Models\ResearchTheme;
use App\Models\RoadmapTopic;
use Illuminate\Database\Eloquent\Collection;

/** Taksonomi roadmap bersifat baca-saja di aplikasi (FR-ROAD-03); diisi lewat seeder. */
class RoadmapRepository
{
    public function getStreams(): Collection
    {
        return ResearchStream::query()->with('themes')->orderBy('name')->get();
    }

    public function getThemes(): Collection
    {
        return ResearchTheme::query()->orderBy('name')->get();
    }

    public function getPkmFocusAreas(): Collection
    {
        return PkmFocusArea::query()->orderBy('name')->get();
    }

    public function getTopics(?WorkType $type = null): Collection
    {
        return RoadmapTopic::query()->with('stream')
            ->when($type !== null, fn ($q) => $q->where('type', $type->value))
            ->orderBy('year')->orderBy('code')->get();
    }

    public function findTopicBySlug(string $slug): ?RoadmapTopic
    {
        return RoadmapTopic::query()->with('stream.themes')->where('slug', trim($slug))->first();
    }

    public function findTopicById(int $id): ?RoadmapTopic
    {
        return RoadmapTopic::query()->with('stream.themes')->find($id);
    }
}
