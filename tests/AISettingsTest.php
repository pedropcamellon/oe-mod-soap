<?php

declare(strict_types=1);

use OpenEMR\Modules\Soap\AI\AIOperationException;
use OpenEMR\Modules\Soap\AI\AISettings;
use OpenEMR\Modules\Soap\AI\ErrorCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AISettingsTest extends TestCase
{
    public function testValidatesExplicitSettingsAndAllowsAnEmptyApiKey(): void
    {
        $settings = AISettings::fromArray([
            'base_url' => 'http://ollama:11434/v1',
            'model' => 'qwen2.5:0.5b',
            'api_key' => '',
            'timeout' => '60',
            'allow_remote' => false,
        ]);

        self::assertSame('qwen2.5:0.5b', $settings->model);
        self::assertSame(60, $settings->timeoutSeconds);
        self::assertSame(11434, $settings->address()['port']);
    }

    public function testMissingRequiredValueIsNotConfigured(): void
    {
        try {
            AISettings::fromArray([]);
            self::fail('Expected missing required values to fail.');
        } catch (AIOperationException $exception) {
            self::assertSame(ErrorCode::NOT_CONFIGURED, $exception->errorCode);
        }
    }

    public function testEmptyRequiredValueIsNotConfigured(): void
    {
        try {
            AISettings::fromArray(array_replace(self::validValues(), ['model' => ' ']));
            self::fail('Expected an empty required value to fail.');
        } catch (AIOperationException $exception) {
            self::assertSame(ErrorCode::NOT_CONFIGURED, $exception->errorCode);
        }
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettingsFailBeforeARequest(array $overrides): void
    {
        try {
            AISettings::fromArray(array_replace(self::validValues(), $overrides));
            self::fail('Expected invalid settings to fail.');
        } catch (AIOperationException $exception) {
            self::assertSame(ErrorCode::INVALID_SETTINGS, $exception->errorCode);
        }
    }

    public static function invalidSettings(): iterable
    {
        yield 'non-http scheme' => [['base_url' => 'ftp://ollama:11434/v1']];
        yield 'missing host' => [['base_url' => 'http:///v1']];
        yield 'userinfo' => [['base_url' => 'http://user:password@ollama:11434/v1']];
        yield 'query string' => [['base_url' => 'http://ollama:11434/v1?token=hidden']];
        yield 'fragment' => [['base_url' => 'http://ollama:11434/v1#fragment']];
        yield 'timeout too short' => [['timeout' => 0]];
        yield 'timeout too long' => [['timeout' => 301]];
        yield 'invalid timeout' => [['timeout' => 'quick']];
    }

    /** @return array<string, mixed> */
    public static function validValues(): array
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
