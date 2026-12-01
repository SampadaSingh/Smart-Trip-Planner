<?php

namespace App\Services\Geographic;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class GeographicException extends RuntimeException
{
    public function __construct(string $message = 'The geographic provider is temporarily unavailable. Please try again.', public readonly int $status = 503, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse|false
    {
        if (! $request->expectsJson()) {
            return false;
        }

        return response()->json(['message' => $this->getMessage()], $this->status, $this->retryAfter ? ['Retry-After' => $this->retryAfter] : []);
    }
}
