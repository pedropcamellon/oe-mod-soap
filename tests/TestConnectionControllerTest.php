<?php

declare(strict_types=1);

use OpenEMR\Modules\Soap\AI\AIFailure;
use OpenEMR\Modules\Soap\AI\ConnectionResult;
use OpenEMR\Modules\Soap\AI\ErrorCode;
use OpenEMR\Modules\Soap\AI\ErrorReporter;
use OpenEMR\Modules\Soap\AI\MockProvider;
use OpenEMR\Modules\Soap\AI\RefinementProviderInterface;
use OpenEMR\Modules\Soap\Controller\TestConnectionController;
use PHPUnit\Framework\TestCase;

final class TestConnectionControllerTest extends TestCase
{
    public function testSuccessfulConnectionReturnsSafeReachabilityDetails(): void
    {
        $response = $this->controller()->handle('POST', 'valid-token');

        self::assertSame(200, $response['status']);
        self::assertSame([
            'ok' => true,
            'code' => null,
            'message' => 'AI connection test succeeded.',
            'reference' => null,
            'reachable' => true,
            'model_available' => true,
        ], $response['body']);
    }

    public function testProviderFailureUsesFixedMessageAndPreservesReference(): void
    {
        $provider = new class implements RefinementProviderInterface {
            public function testConnection(): ConnectionResult
            {
                return ConnectionResult::failure(
                    new AIFailure(ErrorCode::MODEL_NOT_FOUND, 'provider response must not escape', 'ref-1234'),
                    true,
                    false
                );
            }

            public function refine(string $noteText): \OpenEMR\Modules\Soap\AI\RefinementResult
            {
                throw new RuntimeException('Not used in this test.');
            }
        };
        $response = $this->controller(static fn(): RefinementProviderInterface => $provider)->handle('POST', 'valid-token');

        self::assertSame(200, $response['status']);
        self::assertSame('model_not_found', $response['body']['code']);
        self::assertSame('Configured AI model was not found.', $response['body']['message']);
        self::assertSame('ref-1234', $response['body']['reference']);
        self::assertArrayNotHasKey('reachable', $response['body']);
        self::assertArrayNotHasKey('model_available', $response['body']);
    }

    public function testWrongMethodReturns405WithoutCallingDependencies(): void
    {
        $response = $this->controller(
            static fn(): RefinementProviderInterface => throw new RuntimeException('Provider must not be called.')
        )->handle('GET', '');

        self::assertSame(405, $response['status']);
        self::assertSame('Only POST requests are allowed.', $response['body']['message']);
        self::assertNull($response['body']['code']);
    }

    public function testMissingSessionAndMissingAdminAccessReturn403(): void
    {
        $noSession = $this->controller(hasSession: static fn(): bool => false)->handle('POST', 'valid-token');
        self::assertSame(403, $noSession['status']);

        $noAdmin = $this->controller(hasAdminAccess: static fn(): bool => false)->handle('POST', 'valid-token');
        self::assertSame(403, $noAdmin['status']);
        self::assertSame('Access denied.', $noAdmin['body']['message']);
    }

    public function testInvalidCsrfReturns403WithoutCallingProvider(): void
    {
        $response = $this->controller(
            verifyCsrf: static fn(string $token): bool => false,
            providerFactory: static fn(): RefinementProviderInterface => throw new RuntimeException('Provider must not be called.')
        )->handle('POST', 'bad-token');

        self::assertSame(403, $response['status']);
        self::assertSame('The security token is invalid.', $response['body']['message']);
    }

    public function testThrowableReturnsInternalFailureWithoutLeakingDetails(): void
    {
        $logged = [];
        $errors = new ErrorReporter(static function (string $message, array $metadata) use (&$logged): void {
            $logged[] = [$message, $metadata];
        });
        $response = $this->controller(
            providerFactory: static fn(): RefinementProviderInterface => throw new RuntimeException(
                'Sensitive exception with https://private.example/api and secret-key'
            ),
            errors: $errors
        )->handle('POST', 'valid-token');

        self::assertSame(200, $response['status']);
        self::assertSame('internal', $response['body']['code']);
        self::assertSame('AI operation failed.', $response['body']['message']);
        self::assertNotSame('', $response['body']['reference']);
        self::assertStringNotContainsString('private.example', json_encode($response['body']) ?: '');
        self::assertStringNotContainsString('secret-key', json_encode($response['body']) ?: '');
        self::assertStringNotContainsString('private.example', json_encode($logged) ?: '');
        self::assertStringNotContainsString('secret-key', json_encode($logged) ?: '');
    }

    /**
     * @param null|Closure(): RefinementProviderInterface $providerFactory
     * @param null|Closure(): bool $hasSession
     * @param null|Closure(): bool $hasAdminAccess
     * @param null|Closure(string): bool $verifyCsrf
     */
    private function controller(
        ?Closure $providerFactory = null,
        ?Closure $hasSession = null,
        ?Closure $hasAdminAccess = null,
        ?Closure $verifyCsrf = null,
        ?ErrorReporter $errors = null
    ): TestConnectionController {
        return new TestConnectionController(
            $hasSession ?? static fn(): bool => true,
            $hasAdminAccess ?? static fn(): bool => true,
            $verifyCsrf ?? static fn(string $token): bool => $token === 'valid-token',
            $providerFactory ?? static fn(): RefinementProviderInterface => new MockProvider(),
            $errors ?? new ErrorReporter()
        );
    }
}
