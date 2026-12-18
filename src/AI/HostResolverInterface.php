<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

interface HostResolverInterface
{
    /** @return list<string> */
    public function resolve(string $host): array;
}
