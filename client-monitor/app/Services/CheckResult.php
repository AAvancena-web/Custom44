<?php

namespace App\Services;

final class CheckResult
{
    public function __construct(
        public readonly bool $isUp,
        public readonly ?int $statusCode = null,
        public readonly ?int $responseTimeMs = null,
        public readonly ?string $error = null,
    ) {}
}
