<?php

namespace App\Modules\AdsManager\Infrastructure;

use RuntimeException;

/** A Google Ads API (or Google OAuth) failure, already classified and safe to show to an admin. */
class GoogleAdsException extends RuntimeException
{
    public function __construct(string $message, public readonly string $kind = 'rejected')
    {
        parent::__construct($message);
    }

    public function isTokenProblem(): bool
    {
        return $this->kind === 'token';
    }
}
