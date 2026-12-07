<?php

namespace App\Modules\SocialPublishing\Domain\Enums;

enum PostStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Publishing = 'publishing';
    case Published = 'published';
    case Failed = 'failed';

    /** Still editable: nothing has gone out yet. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Scheduled, self::Failed], true);
    }
}
