<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

final readonly class ConnectionResult
{
    private function __construct(
        public bool $reachable,
        public bool $modelAvailable,
        public ?AIFailure $failure
    ) {
    }

    public static function success(): self
    {
        return new self(true, true, null);
    }

    public static function failure(
        AIFailure $failure,
        bool $reachable = false,
        bool $modelAvailable = false
    ): self
    {
        return new self($reachable, $modelAvailable, $failure);
    }

    public function isSuccessful(): bool
    {
        return $this->failure === null;
    }
}
