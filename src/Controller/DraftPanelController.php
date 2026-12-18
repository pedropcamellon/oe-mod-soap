<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\Controller;

use Closure;
use OpenEMR\Modules\Soap\Access\AccessDecision;
use Throwable;

final class DraftPanelController
{
    /**
     * @param Closure(): bool $hasSession
     * @param Closure(): AccessDecision $checkAccess
     * @param Closure(): string $csrfToken
     * @param Closure(): string $draftUrl
     */
    public function __construct(
        private readonly Closure $hasSession,
        private readonly Closure $checkAccess,
        private readonly Closure $csrfToken,
        private readonly Closure $draftUrl,
        private readonly object $twig
    ) {
    }

    /**
     * @return array{status: int, body: string}
     */
    public function handle(string $method): array
    {
        if (strtoupper($method) !== 'GET') {
            return ['status' => 405, 'body' => ''];
        }

        try {
            if (!(($this->hasSession)())) {
                return $this->renderMessage('Access denied.');
            }

            $decision = ($this->checkAccess)();
            if (!$decision->allowed) {
                $message = in_array($decision->reason, ['no_patient', 'no_encounter'], true)
                    ? 'Open a patient visit to use drafts.'
                    : 'Access denied.';
                return $this->renderMessage($message);
            }

            $rendered = call_user_func([$this->twig, 'render'], 'soap-draft-panel.html.twig', [
                'csrfToken' => ($this->csrfToken)(),
                'draftUrl' => ($this->draftUrl)(),
                'contextMessage' => '',
            ]);

            return is_string($rendered)
                ? ['status' => 200, 'body' => $rendered]
                : ['status' => 500, 'body' => ''];
        } catch (Throwable) {
            return ['status' => 500, 'body' => ''];
        }
    }

    /**
     * @return array{status: 200, body: string}|array{status: 500, body: string}
     */
    private function renderMessage(string $message): array
    {
        $rendered = call_user_func([$this->twig, 'render'], 'soap-draft-panel.html.twig', [
            'csrfToken' => '',
            'draftUrl' => '',
            'contextMessage' => $message,
        ]);

        return is_string($rendered)
            ? ['status' => 200, 'body' => $rendered]
            : ['status' => 500, 'body' => ''];
    }
}
