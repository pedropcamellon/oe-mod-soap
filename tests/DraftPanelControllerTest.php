<?php

declare(strict_types=1);

use OpenEMR\Modules\Soap\Access\AccessDecision;
use OpenEMR\Modules\Soap\Controller\DraftPanelController;
use PHPUnit\Framework\TestCase;

final class DraftPanelControllerTest extends TestCase
{
    public function testAllowedContextRendersControlsWithoutContextStamps(): void
    {
        $twig = $this->twig();
        $csrfCalls = 0;
        $urlCalls = 0;
        $response = $this->controller(
            checkAccess: static fn(): AccessDecision => AccessDecision::allow(),
            csrfToken: static function () use (&$csrfCalls): string {
                $csrfCalls++;
                return 'csrf-token';
            },
            draftUrl: static function () use (&$urlCalls): string {
                $urlCalls++;
                return '/draft.php';
            },
            twig: $twig,
        )->handle('GET');

        self::assertSame(200, $response['status']);
        self::assertStringContainsString('data-soap-ai="input"', $response['body']);
        self::assertStringContainsString('data-soap-ai="button"', $response['body']);
        self::assertStringNotContainsString('data-pid=', $response['body']);
        self::assertStringNotContainsString('data-encounter=', $response['body']);
        self::assertStringNotContainsString('data-form-id=', $response['body']);
        self::assertSame('soap-draft-panel.html.twig', $twig->templateName);
        self::assertSame([
            'csrfToken' => 'csrf-token',
            'draftUrl' => '/draft.php',
            'contextMessage' => '',
        ], $twig->context);
        self::assertSame(1, $csrfCalls);
        self::assertSame(1, $urlCalls);
    }

    public function testNonGetRequestReturns405(): void
    {
        $response = $this->controller()->handle('POST');

        self::assertSame(405, $response['status']);
        self::assertSame('', $response['body']);
    }

    /**
     * @param null|Closure(): bool $hasSession
     * @param null|Closure(): AccessDecision $checkAccess
     * @param null|Closure(): string $csrfToken
     * @param null|Closure(): string $draftUrl
     */
    private function controller(
        ?Closure $hasSession = null,
        ?Closure $checkAccess = null,
        ?Closure $csrfToken = null,
        ?Closure $draftUrl = null,
        ?object $twig = null
    ): DraftPanelController {
        return new DraftPanelController(
            $hasSession ?? static fn(): bool => true,
            $checkAccess ?? static fn(): AccessDecision => AccessDecision::allow(),
            $csrfToken ?? static fn(): string => 'csrf-token',
            $draftUrl ?? static fn(): string => '/draft.php',
            $twig ?? $this->twig()
        );
    }

    private function twig(): object
    {
        return new class {
            public ?string $templateName = null;

            /** @var array<string, mixed> */
            public array $context = [];

            /** @param array<string, mixed> $context */
            public function render(string $templateName, array $context): string
            {
                $this->templateName = $templateName;
                $this->context = $context;
                if ($context['contextMessage'] !== '') {
                    return '<section data-soap-ai="panel"><div data-soap-ai="context-message">'
                        . $context['contextMessage'] . '</div></section>';
                }

                return '<section data-soap-ai="panel" data-soap-ai="input" data-soap-ai="button"></section>';
            }
        };
    }
}
