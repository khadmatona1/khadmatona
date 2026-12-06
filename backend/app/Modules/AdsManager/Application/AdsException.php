<?php

namespace App\Modules\AdsManager\Application;

use RuntimeException;

/** A refusal the admin should read (shown as the API error message). */
class AdsException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly string $errorCode = 'ads_error')
    {
        parent::__construct($message);
    }
}
