<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\Controller;

use Closure;
use Throwable;

final class DraftPanelController
{
    /**
     * @param Closure(): bool $hasSession
     * @param Closure(): bool $hasNotesAccess
     */
    public function __construct(
        private readonly Closure $hasSession,
        private readonly Closure $hasNotesAccess,
        private readonly object $twig
    ) {
    }

    /**
     * @return array{status: int, body: string}
     */
    public function handle(string $method, string $csrfToken, string $draftUrl): array
    {
        if (strtoupper($method) !== 'GET') {
            return ['status' => 405, 'body' => ''];
        }

        try {
            if (!(($this->hasSession)()) || !(($this->hasNotesAccess)())) {
                return ['status' => 403, 'body' => ''];
            }

            $rendered = call_user_func([$this->twig, 'render'], 'soap-draft-panel.html.twig', [
                'csrfToken' => $csrfToken,
                'draftUrl' => $draftUrl,
            ]);

            return is_string($rendered)
                ? ['status' => 200, 'body' => $rendered]
                : ['status' => 500, 'body' => ''];
        } catch (Throwable) {
            return ['status' => 500, 'body' => ''];
        }
    }
}
