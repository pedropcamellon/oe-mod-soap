<?php

declare(strict_types=1);

use OpenEMR\Modules\Soap\Controller\DraftPanelController;
use PHPUnit\Framework\TestCase;

final class DraftPanelControllerTest extends TestCase
{
    public function testGetRendersTwigPanelWithRouteData(): void
    {
        $twig = new class {
            public ?string $templateName = null;

            /** @var array<string, mixed> */
            public array $context = [];

            /** @param array<string, mixed> $context */
            public function render(string $templateName, array $context): string
            {
                $this->templateName = $templateName;
                $this->context = $context;
                return '<section data-soap-ai="panel"></section>';
            }
        };

        $response = $this->controller(twig: $twig)->handle('GET', 'csrf-token', '/draft.php');

        self::assertSame(200, $response['status']);
        self::assertStringContainsString('data-soap-ai="panel"', $response['body']);
        self::assertSame('soap-draft-panel.html.twig', $twig->templateName);
        self::assertSame(['csrfToken' => 'csrf-token', 'draftUrl' => '/draft.php'], $twig->context);
    }

    public function testNonGetRequestReturns405(): void
    {
        $response = $this->controller()->handle('POST', '', '');

        self::assertSame(405, $response['status']);
        self::assertSame('', $response['body']);
    }

    public function testMissingSessionOrNotesAccessReturns403(): void
    {
        $noSession = $this->controller(hasSession: static fn(): bool => false)
            ->handle('GET', '', '');
        self::assertSame(403, $noSession['status']);

        $noNotesAccess = $this->controller(hasNotesAccess: static fn(): bool => false)
            ->handle('GET', '', '');
        self::assertSame(403, $noNotesAccess['status']);
    }

    /**
     * @param null|Closure(): bool $hasSession
     * @param null|Closure(): bool $hasNotesAccess
     */
    private function controller(
        ?Closure $hasSession = null,
        ?Closure $hasNotesAccess = null,
        ?object $twig = null
    ): DraftPanelController {
        return new DraftPanelController(
            $hasSession ?? static fn(): bool => true,
            $hasNotesAccess ?? static fn(): bool => true,
            $twig ?? new class {
                public function render(string $templateName, array $context): string
                {
                    return '<section data-soap-ai="panel"></section>';
                }
            }
        );
    }
}
