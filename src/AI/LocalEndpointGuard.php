<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

final class LocalEndpointGuard
{
    public function __construct(private readonly HostResolverInterface $resolver = new SystemHostResolver())
    {
    }

    public function check(AISettings $settings): GuardedEndpoint
    {
        $address = $settings->address();
        $addresses = $this->resolver->resolve($address['host']);
        if ($addresses === []) {
            throw new AIOperationException(ErrorCode::UNREACHABLE);
        }

        foreach ($addresses as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                throw new AIOperationException(ErrorCode::REMOTE_NOT_ALLOWED);
            }
            if (!$settings->allowRemote && !self::isLocalAddress($ip)) {
                throw new AIOperationException(ErrorCode::REMOTE_NOT_ALLOWED);
            }
        }

        return new GuardedEndpoint($address['host'], $address['port'], array_values(array_unique($addresses)));
    }

    private static function isLocalAddress(string $address): bool
    {
        $packed = inet_pton($address);
        if ($packed === false) {
            return false;
        }
        if (strlen($packed) === 4) {
            return self::inIpv4Range($packed, '127.0.0.0', 8)
                || self::inIpv4Range($packed, '10.0.0.0', 8)
                || self::inIpv4Range($packed, '172.16.0.0', 12)
                || self::inIpv4Range($packed, '192.168.0.0', 16)
                || self::inIpv4Range($packed, '169.254.0.0', 16);
        }

        if (substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
            return self::isLocalAddress(inet_ntop(substr($packed, 12)) ?: '');
        }

        return $packed === str_repeat("\0", 15) . "\x01"
            || (ord($packed[0]) & 0xfe) === 0xfc
            || (ord($packed[0]) === 0xfe && (ord($packed[1]) & 0xc0) === 0x80);
    }

    private static function inIpv4Range(string $address, string $range, int $prefix): bool
    {
        $network = inet_pton($range);
        if ($network === false) {
            return false;
        }
        $bytes = intdiv($prefix, 8);
        $remainingBits = $prefix % 8;
        if (substr($address, 0, $bytes) !== substr($network, 0, $bytes)) {
            return false;
        }
        if ($remainingBits === 0) {
            return true;
        }
        $mask = (0xff << (8 - $remainingBits)) & 0xff;
        return (ord($address[$bytes]) & $mask) === (ord($network[$bytes]) & $mask);
    }
}
