<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

final readonly class AIFailure
{
    public function __construct(
        public ErrorCode $code,
        public string $message,
        public string $referenceId
    ) {
    }
}
