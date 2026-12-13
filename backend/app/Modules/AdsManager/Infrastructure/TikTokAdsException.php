<?php

namespace App\Modules\AdsManager\Infrastructure;

use RuntimeException;

/** A TikTok API for Business failure, already classified and safe to show to an admin. */
class TikTokAdsException extends RuntimeException
{
    public function __construct(string $message, public readonly string $kind = 'rejected', public readonly int $tiktokCode = 0)
    {
        parent::__construct($message);
    }

    public function isTokenProblem(): bool
    {
        return $this->kind === 'token';
    }
}
