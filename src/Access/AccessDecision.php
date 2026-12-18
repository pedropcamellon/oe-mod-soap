<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\Access;

final readonly class AccessDecision
{
    private function __construct(
        public bool $allowed,
        public int $status,
        public string $reason,
    ) {
    }

    public static function allow(): self
    {
        return new self(true, 200, 'allowed');
    }

    public static function deny(string $reason): self
    {
        return new self(false, 403, $reason);
    }
}
