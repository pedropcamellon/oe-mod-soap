<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

final readonly class GuardedEndpoint
{
    /** @param list<string> $addresses */
    public function __construct(
        public string $host,
        public int $port,
        public array $addresses
    ) {
    }

    /** @return list<string> */
    public function curlResolveEntries(): array
    {
        if (filter_var($this->host, FILTER_VALIDATE_IP) !== false) {
            return [];
        }
        return array_map(
            fn(string $address): string => $this->host . ':' . $this->port . ':' .
                (str_contains($address, ':') ? '[' . $address . ']' : $address),
            $this->addresses
        );
    }
}
