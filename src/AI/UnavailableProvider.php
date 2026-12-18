<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

final class UnavailableProvider implements RefinementProviderInterface
{
    public function __construct(
        private readonly ErrorCode $errorCode,
        private readonly ErrorReporter $errors = new ErrorReporter()
    ) {
    }

    public function testConnection(): ConnectionResult
    {
        return ConnectionResult::failure($this->failure());
    }

    public function refine(string $noteText): RefinementResult
    {
        return RefinementResult::failure($this->failure());
    }

    private function failure(): AIFailure
    {
        return $this->errors->failure($this->errorCode, 'unknown');
    }
}
