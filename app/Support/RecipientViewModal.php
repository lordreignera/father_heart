<?php

namespace App\Support;

use App\Models\Assessment;
use App\Models\User;

class RecipientViewModal
{
    public function relations(User $user): array
    {
        if (! $user->can('route-admin-assessments-show')) {
            return ['latestAssessment.district', 'latestAssessment.distributionEvent.district', 'distributionEvents.district'];
        }

        return [
            'latestAssessment.district', 'latestAssessment.subcounty', 'latestAssessment.distributionEvent.district',
            'latestAssessment.legacySource', 'latestAssessment.photos', 'latestAssessment.mediaConsents',
            'latestAssessment.assessor', 'latestAssessment.legacyVerifier', 'latestRatedAssessment',
            'pendingLegacyAssessment', 'distributionEvents.district',
        ];
    }

    /** @param iterable<Assessment|null> $assessments */
    public function legacyPhotos(iterable $assessments, User $user): array
    {
        if (! $user->can('route-admin-assessments-show') || ! $user->can('route-admin-assessments-legacy-photo') || ! config('legacy.media_ready')) return [];

        $media = app(LegacyMedia::class);
        $photos = [];
        foreach ($assessments as $assessment) {
            if (! $assessment?->legacySource) continue;
            $original = $assessment->legacySource->raw_payload;
            foreach (['before' => 'beforee', 'after' => 'afterr'] as $kind => $field) {
                $photos[$assessment->id][$kind] = $media->imagePath($original[$field] ?? null) !== null;
            }
        }

        return $photos;
    }
}
