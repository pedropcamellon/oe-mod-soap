<?php

declare(strict_types=1);

use OpenEMR\Modules\Soap\AI\AIFailure;
use OpenEMR\Modules\Soap\AI\ConnectionResult;
use OpenEMR\Modules\Soap\AI\ErrorCode;
use OpenEMR\Modules\Soap\AI\ErrorReporter;
use OpenEMR\Modules\Soap\AI\MockProvider;
use OpenEMR\Modules\Soap\AI\RefinementProviderInterface;
use OpenEMR\Modules\Soap\AI\RefinementResult;
use OpenEMR\Modules\Soap\AI\SoapSections;
use OpenEMR\Modules\Soap\Controller\DraftController;
use PHPUnit\Framework\TestCase;

final class DraftControllerTest extends TestCase
{
    public function testWrongMethodReturns405(): void
    {
        $response = $this->controller()->handle('GET', []);

        self::assertSame(405, $response['status']);
        self::assertFalse($response['body']['ok']);
    }

    public function testSessionAclAndCsrfRejectionsReturn403(): void
    {
        $noSession = $this->controller(hasSession: static fn(): bool => false)
            ->handle('POST', $this->validInput());
        self::assertSame(403, $noSession['status']);

        $noNotesAccess = $this->controller(hasNotesAccess: static fn(): bool => false)
            ->handle('POST', $this->validInput());
        self::assertSame(403, $noNotesAccess['status']);

        $badToken = $this->controller(verifyCsrf: static fn(string $token): bool => false)
            ->handle('POST', $this->validInput());
        self::assertSame(403, $badToken['status']);
    }

    public function testProviderReceivesTrimmedInputTextWithoutChangingRequest(): void
    {
        $input = array_replace($this->validInput(), ['input_text' => '  casual note, knee hurts.  ']);
        $provider = new class implements RefinementProviderInterface {
            public function testConnection(): \OpenEMR\Modules\Soap\AI\ConnectionResult
            {
                return \OpenEMR\Modules\Soap\AI\ConnectionResult::success();
            }

            public function refine(string $noteText): RefinementResult
            {
                return RefinementResult::success(new SoapSections(
                    $noteText,
                    'normal exam',
                    'likely tension headache',
                    'rest and hydration'
                ));
            }
        };
        $response = $this->controller(
            providerFactory: static fn(): RefinementProviderInterface => $provider
        )->handle('POST', $input);

        self::assertSame(200, $response['status']);
        self::assertTrue($response['body']['ok']);
        self::assertSame('casual note, knee hurts.', $response['body']['sections']['subjective']);
        self::assertSame([
            'subjective' => 'casual note, knee hurts.',
            'objective' => 'normal exam',
            'assessment' => 'likely tension headache',
            'plan' => 'rest and hydration',
        ], $response['body']['sections']);
        self::assertSame((new SoapSections(
            'casual note, knee hurts.',
            'normal exam',
            'likely tension headache',
            'rest and hydration'
        ))->toLabeledText(), $response['body']['draft']);
        self::assertSame('  casual note, knee hurts.  ', $input['input_text']);
    }

    public function testProviderFailureMapsToFixedMessageAndReference(): void
    {
        $provider = new class implements RefinementProviderInterface {
            public function testConnection(): \OpenEMR\Modules\Soap\AI\ConnectionResult
            {
                return \OpenEMR\Modules\Soap\AI\ConnectionResult::success();
            }

            public function refine(string $noteText): RefinementResult
            {
                return RefinementResult::failure(
                    new AIFailure(ErrorCode::UNREACHABLE, 'secret provider response', 'ref-5678')
                );
            }
        };
        $response = $this->controller(
            providerFactory: static fn(): RefinementProviderInterface => $provider
        )->handle('POST', $this->validInput());

        self::assertFalse($response['body']['ok']);
        self::assertSame('unreachable', $response['body']['code']);
        self::assertSame('AI service could not be reached.', $response['body']['message']);
        self::assertSame('ref-5678', $response['body']['reference']);
        self::assertStringNotContainsString('secret provider response', json_encode($response['body']) ?: '');
    }

    public function testSuccessfulResultWithoutSectionsMapsToSafeBadResponse(): void
    {
        $reflection = new \ReflectionClass(RefinementResult::class);
        $result = $reflection->newInstanceWithoutConstructor();
        $constructor = $reflection->getConstructor();
        self::assertNotNull($constructor);
        $constructor->invoke($result, 'untrusted response', null, null);

        $provider = new class($result) implements RefinementProviderInterface {
            public function __construct(private readonly RefinementResult $result)
            {
            }

            public function testConnection(): \OpenEMR\Modules\Soap\AI\ConnectionResult
            {
                return \OpenEMR\Modules\Soap\AI\ConnectionResult::success();
            }

            public function refine(string $noteText): RefinementResult
            {
                return $this->result;
            }
        };
        $response = $this->controller(
            providerFactory: static fn(): RefinementProviderInterface => $provider
        )->handle('POST', $this->validInput());

        self::assertSame('bad_response', $response['body']['code']);
        self::assertSame('AI service returned an unreadable response.', $response['body']['message']);
        self::assertNotSame('', $response['body']['reference']);
        self::assertStringNotContainsString('untrusted response', json_encode($response['body']) ?: '');
    }

    public function testOversizedInputIsRejectedBeforeProviderCall(): void
    {
        $response = $this->controller(
            providerFactory: static fn(): RefinementProviderInterface => throw new \RuntimeException('Must not call provider.')
        )->handle('POST', array_replace($this->validInput(), ['input_text' => str_repeat('x', 10001)]));

        self::assertSame(413, $response['status']);
        self::assertSame('Text to refine must be 10,000 characters or fewer.', $response['body']['message']);
        self::assertNull($response['body']['code']);
    }

    public function testEmptyInputReturns422WithoutCallingProvider(): void
    {
        $response = $this->controller(
            providerFactory: static fn(): RefinementProviderInterface => throw new \RuntimeException('Must not call provider.')
        )->handle('POST', array_replace($this->validInput(), ['input_text' => " \t\n "]));

        self::assertSame(422, $response['status']);
        self::assertFalse($response['body']['ok']);
        self::assertNull($response['body']['code']);
        self::assertSame('Enter text to refine.', $response['body']['message']);
        self::assertNull($response['body']['reference']);
    }

    public function testLegacySoapSectionsAreNotAcceptedAsInputText(): void
    {
        $input = [
            'subjective' => 'old field',
            'objective' => 'old field',
            'assessment' => 'old field',
            'plan' => 'old field',
            'csrf_token_form' => 'valid-token',
        ];
        $response = $this->controller(
            providerFactory: static fn(): RefinementProviderInterface => throw new \RuntimeException('Must not call provider.')
        )->handle('POST', $input);

        self::assertSame(422, $response['status']);
        self::assertSame('Enter text to refine.', $response['body']['message']);
    }

    public function testMaximumInputLengthIsAccepted(): void
    {
        $response = $this->controller(
            providerFactory: fn(): RefinementProviderInterface => $this->identityProvider()
        )->handle('POST', array_replace($this->validInput(), ['input_text' => str_repeat('x', 10000)]));

        self::assertSame(200, $response['status']);
        self::assertSame(10000, strlen($response['body']['sections']['subjective']));
    }

    public function testThrowableReturnsInternalMessageWithoutLeakingDetails(): void
    {
        $logged = [];
        $errors = new ErrorReporter(static function (string $message, array $metadata) use (&$logged): void {
            $logged[] = [$message, $metadata];
        });
        $response = $this->controller(
            providerFactory: static fn(): RefinementProviderInterface => throw new \RuntimeException(
                'secret note plus https://private.example/api'
            ),
            errors: $errors
        )->handle('POST', $this->validInput());

        self::assertSame('internal', $response['body']['code']);
        self::assertSame('AI operation failed.', $response['body']['message']);
        self::assertNotSame('', $response['body']['reference']);
        self::assertStringNotContainsString('private.example', json_encode($response['body']) ?: '');
        self::assertStringNotContainsString('secret note', json_encode($logged) ?: '');
        self::assertStringNotContainsString('private.example', json_encode($logged) ?: '');
    }

    /**
     * @param null|Closure(): RefinementProviderInterface $providerFactory
     * @param null|Closure(): bool $hasSession
     * @param null|Closure(): bool $hasNotesAccess
     * @param null|Closure(string): bool $verifyCsrf
     */
    private function controller(
        ?Closure $providerFactory = null,
        ?Closure $hasSession = null,
        ?Closure $hasNotesAccess = null,
        ?Closure $verifyCsrf = null,
        ?ErrorReporter $errors = null
    ): DraftController {
        return new DraftController(
            $hasSession ?? static fn(): bool => true,
            $hasNotesAccess ?? static fn(): bool => true,
            $verifyCsrf ?? static fn(string $token): bool => $token === 'valid-token',
            $providerFactory ?? static fn(): RefinementProviderInterface => new MockProvider(),
            $errors ?? new ErrorReporter()
        );
    }

    private function identityProvider(): RefinementProviderInterface
    {
        return new class implements RefinementProviderInterface {
            public function testConnection(): ConnectionResult
            {
                return ConnectionResult::success();
            }

            public function refine(string $noteText): RefinementResult
            {
                return RefinementResult::success(new SoapSections($noteText, '', '', ''));
            }
        };
    }

    /** @return array<string, string> */
    private function validInput(): array
    {
        return [
            'input_text' => 'mild headache',
            'csrf_token_form' => 'valid-token',
        ];
    }
}
