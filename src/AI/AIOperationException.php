<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

use RuntimeException;

final class AIOperationException extends RuntimeException
{
    public function __construct(
        public readonly ErrorCode $errorCode,
        public readonly ?int $httpStatus = null
    ) {
        parent::__construct($errorCode->value);
    }
}
