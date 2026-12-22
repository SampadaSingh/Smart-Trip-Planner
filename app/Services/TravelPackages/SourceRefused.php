<?php

namespace App\Services\TravelPackages;

use RuntimeException;

/** The source did not serve a page. $blocked: a refusal (robots, 401/403/429, challenge) rather than a fault. */
final class SourceRefused extends RuntimeException
{
    public function __construct(string $message, public readonly bool $blocked = false, public readonly bool $stop = false)
    {
        parent::__construct($message);
    }
}
