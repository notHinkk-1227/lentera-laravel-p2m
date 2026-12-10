<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Work;
use Illuminate\Support\Collection;

/**
 * Peringkat "karya serupa". Skor sama dengan proyek lama:
 * topik roadmap sama +3, tiap SDG sama +2, tiap kata kunci sama +1, prodi sama +1 (sekali).
 * Skor 0 tidak ditampilkan.
 *
 * Kandidat harus sudah memuat relasi sdgs dan keywords
 * (lihat WorkRepository::findSimilarCandidates).
 */
class SimilarWorkService
{
    /**
     * @param  Collection<int, Work>  $candidates
     * @return Collection<int, array{work: Work, score: int, reasons: array<int, string>}>
     */
    public function rank(Work $current, Collection $candidates, int $limit = 5): Collection
    {
        return $candidates
            ->map(fn (Work $candidate): array => $this->score($current, $candidate))
            ->filter(fn (array $item): bool => $item['score'] > 0)
            ->sortByDesc('score')
            ->take($limit)
            ->values();
    }

    /**
     * @return array{work: Work, score: int, reasons: array<int, string>}
     */
    private function score(Work $current, Work $other): array
    {
        $score = 0;
        $reasons = [];

        if ($current->roadmap_topic_id !== null && $current->roadmap_topic_id === $other->roadmap_topic_id) {
            $score += 3;
            $reasons[] = __('Topik roadmap sama');
        }

        $mine = $current->keywords->pluck('keyword')->map(fn (string $k): string => mb_strtolower($k))->all();
        $sharedKeywords = $other->keywords->pluck('keyword')
            ->filter(fn (string $k): bool => in_array(mb_strtolower($k), $mine, true))
            ->values()->all();
        if ($sharedKeywords !== []) {
            $score += count($sharedKeywords);
            $reasons[] = __('Kata kunci: :list', ['list' => implode(', ', $sharedKeywords)]);
        }

        $sharedSdgs = $other->sdgs->pluck('number')
            ->intersect($current->sdgs->pluck('number'))->sort()->values()->all();
        if ($sharedSdgs !== []) {
            $score += count($sharedSdgs) * 2;
            $reasons[] = 'SDG '.implode(', ', $sharedSdgs);
        }

        if ($current->study_program_id !== null && $current->study_program_id === $other->study_program_id) {
            $score += 1;
            $reasons[] = __('Prodi sama');
        }

        return ['work' => $other, 'score' => $score, 'reasons' => $reasons];
    }
}
