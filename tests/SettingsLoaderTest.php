<?php

declare(strict_types=1);

use OpenEMR\Modules\Soap\AI\SettingsLoader;
use PHPUnit\Framework\TestCase;

final class SettingsLoaderTest extends TestCase
{
    public function testNonEmptyOperatorEnvironmentProviderOverridesStoredProvider(): void
    {
        $provider = SettingsLoader::providerWithEnvironmentOverride(
            'openai_compatible',
            static fn(string $name): string => $name === 'OE_MOD_SOAP_AI_PROVIDER' ? 'mock' : '',
        );

        self::assertSame('mock', $provider);
    }

    public function testEmptyOperatorEnvironmentProviderKeepsStoredProvider(): void
    {
        $provider = SettingsLoader::providerWithEnvironmentOverride(
            'openai_compatible',
            static fn(string $name): string => '',
        );

        self::assertSame('openai_compatible', $provider);
    }
}
