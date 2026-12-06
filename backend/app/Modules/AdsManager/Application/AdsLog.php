<?php

namespace App\Modules\AdsManager\Application;

use App\Models\User;
use App\Modules\AdsManager\Domain\Models\AdActionLog;

/** History of budget changes, activations, edits and user actions (spec §16). */
final class AdsLog
{
    /** @param  array<string, mixed>  $details */
    public static function record(?User $user, string $action, string $summary, ?string $subjectType = null, ?int $subjectId = null, array $details = []): void
    {
        AdActionLog::create([
            'user_id' => $user?->id,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'summary' => mb_substr($summary, 0, 250),
            'details' => $details ?: null,
            'created_at' => now(),
        ]);
    }
}
