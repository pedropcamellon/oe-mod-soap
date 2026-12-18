<?php

declare(strict_types=1);

use OpenEMR\Modules\Soap\AI\AISettings;
use OpenEMR\Modules\Soap\AI\ErrorCode;
use OpenEMR\Modules\Soap\AI\HostResolverInterface;
use OpenEMR\Modules\Soap\AI\LocalEndpointGuard;
use OpenEMR\Modules\Soap\AI\AIOperationException;
use PHPUnit\Framework\TestCase;

final class LocalEndpointGuardTest extends TestCase
{
    public function testAllowsLoopbackPrivateAndLinkLocalAddressesAndPinsDns(): void
    {
        foreach (['127.0.0.1', '10.0.0.9', '172.20.1.2', '192.168.1.4', '169.254.2.3', '::1', 'fd00::1', 'fe80::1'] as $ip) {
            $guard = new LocalEndpointGuard(new FixedHostResolver([$ip]));
            $endpoint = $guard->check(AISettings::fromArray($this->values()));
            self::assertNotSame([], $endpoint->addresses);
        }

        $guard = new LocalEndpointGuard(new FixedHostResolver(['172.22.0.4']));
        self::assertSame(
            ['ollama:11434:172.22.0.4'],
            $guard->check(AISettings::fromArray($this->values()))->curlResolveEntries()
        );
    }

    public function testRejectsRemoteAddressesAndReportsUnresolvableHostsAsUnreachable(): void
    {
        foreach ([['8.8.8.8'], ['10.0.0.2', '203.0.113.5']] as $addresses) {
            try {
                (new LocalEndpointGuard(new FixedHostResolver($addresses)))
                    ->check(AISettings::fromArray($this->values()));
                self::fail('Expected remote or unresolved addresses to be rejected.');
            } catch (AIOperationException $exception) {
                self::assertSame(ErrorCode::REMOTE_NOT_ALLOWED, $exception->errorCode);
            }
        }

        try {
            (new LocalEndpointGuard(new FixedHostResolver([])))
                ->check(AISettings::fromArray($this->values()));
            self::fail('Expected unresolved hosts to be unreachable.');
        } catch (AIOperationException $exception) {
            self::assertSame(ErrorCode::UNREACHABLE, $exception->errorCode);
        }
    }

    public function testAllowsRemoteAddressesOnlyWhenExplicitlyEnabled(): void
    {
        $values = $this->values();
        $values['allow_remote'] = true;
        $endpoint = (new LocalEndpointGuard(new FixedHostResolver(['203.0.113.10'])))
            ->check(AISettings::fromArray($values));

        self::assertSame(['ollama:11434:203.0.113.10'], $endpoint->curlResolveEntries());
    }

    /** @return array<string, mixed> */
    private function values(): array
    {
        return [
            'base_url' => 'http://ollama:11434/v1',
            'model' => 'qwen2.5:0.5b',
            'api_key' => '',
            'timeout' => 60,
            'allow_remote' => false,
        ];
    }
}

final class FixedHostResolver implements HostResolverInterface
{
    /** @param list<string> $addresses */
    public function __construct(private readonly array $addresses)
    {
    }

    public function resolve(string $host): array
    {
        return $this->addresses;
    }
}
