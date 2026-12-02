<?php

namespace App\Services;

use App\Models\Destination;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ItemBasedCollaborativeFiltering
{
    public function recommendForUser(int|string|null $userId): Collection
    {
        $ratings = DB::table('ulasan')
            ->select('wisatawan_id', 'destinations_id', 'rating')
            ->get();

        $matrix = [];
        foreach ($ratings as $rating) {
            $matrix[$rating->wisatawan_id][$rating->destinations_id] = $rating->rating;
        }

        $itemVectors = [];
        foreach ($matrix as $reviewerId => $userRatings) {
            foreach ($userRatings as $itemId => $rating) {
                $itemVectors[$itemId][$reviewerId] = $rating;
            }
        }

        $similarityMatrix = [];
        foreach ($itemVectors as $itemA => $ratingsA) {
            foreach ($itemVectors as $itemB => $ratingsB) {
                if ($itemA == $itemB) {
                    continue;
                }

                $similarityMatrix[$itemA][$itemB] = $this->cosineSimilarity($ratingsA, $ratingsB);
            }
        }

        $userRatings = $matrix[$userId] ?? [];
        $predictions = [];

        foreach ($similarityMatrix as $itemId => $similarItems) {
            if (isset($userRatings[$itemId])) {
                continue;
            }

            $score = 0.0;
            $similarityTotal = 0.0;

            foreach ($similarItems as $otherItemId => $similarity) {
                if (isset($userRatings[$otherItemId])) {
                    $score += $similarity * $userRatings[$otherItemId];
                    $similarityTotal += $similarity;
                }
            }

            if ($similarityTotal > 0) {
                $predictions[$itemId] = $score / $similarityTotal;
            }
        }

        arsort($predictions, SORT_NUMERIC);
        $topIds = array_slice(array_keys($predictions), 0, 6);
        $destinationsById = Destination::whereIn('id', $topIds)
            ->get()
            ->keyBy('id');

        return collect($topIds)
            ->map(fn ($id) => $destinationsById->get($id))
            ->filter()
            ->values();
    }

    public function cosineSimilarity(array $vec1, array $vec2): float
    {
        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        $userIds = array_unique(array_merge(array_keys($vec1), array_keys($vec2)));

        foreach ($userIds as $userId) {
            $valueA = (float) ($vec1[$userId] ?? 0);
            $valueB = (float) ($vec2[$userId] ?? 0);

            $dot += $valueA * $valueB;
            $normA += $valueA * $valueA;
            $normB += $valueB * $valueB;
        }

        $denominator = sqrt($normA) * sqrt($normB);

        return $denominator > 0 ? $dot / $denominator : 0.0;
    }
}