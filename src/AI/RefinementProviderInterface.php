<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

interface RefinementProviderInterface
{
    public function testConnection(): ConnectionResult;

    public function refine(string $noteText): RefinementResult;
}
