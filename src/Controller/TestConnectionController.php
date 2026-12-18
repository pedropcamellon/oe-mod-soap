<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\Controller;

use Closure;
use OpenEMR\Modules\Soap\AI\ConnectionResult;
use OpenEMR\Modules\Soap\AI\ErrorCode;
use OpenEMR\Modules\Soap\AI\ErrorReporter;
use OpenEMR\Modules\Soap\AI\RefinementProviderInterface;
use Throwable;

final class TestConnectionController
{
    /**
     * @param Closure(): bool $hasSession
     * @param Closure(): bool $hasAdminAccess
     * @param Closure(string): bool $verifyCsrf
     * @param Closure(): RefinementProviderInterface $providerFactory
     */
    public function __construct(
        private readonly Closure $hasSession,
        private readonly Closure $hasAdminAccess,
        private readonly Closure $verifyCsrf,
        private readonly Closure $providerFactory,
        private readonly ErrorReporter $errors
    ) {
    }

    /**
     * @return array{
     *     status: int,
     *     body: array{
     *         ok: bool,
     *         code: ?string,
     *         message: string,
     *         reference: ?string,
     *         reachable?: bool,
     *         model_available?: bool
     *     }
     * }
     */
    public function handle(string $method, string $csrfToken): array
    {
        if (strtoupper($method) !== 'POST') {
            return $this->httpFailure(405, 'Only POST requests are allowed.');
        }

        try {
            if (!(($this->hasSession)()) || !(($this->hasAdminAccess)())) {
                return $this->httpFailure(403, 'Access denied.');
            }

            if (!(($this->verifyCsrf)($csrfToken))) {
                return $this->httpFailure(403, 'The security token is invalid.');
            }

            $result = (($this->providerFactory)())->testConnection();
            if ($result->isSuccessful()) {
                return [
                    'status' => 200,
                    'body' => [
                        'ok' => true,
                        'code' => null,
                        'message' => $this->translate('AI connection test succeeded.'),
                        'reference' => null,
                        'reachable' => $result->reachable,
                        'model_available' => $result->modelAvailable,
                    ],
                ];
            }

            return $this->providerFailure($result);
        } catch (Throwable $exception) {
            $failure = $this->errors->failure(ErrorCode::INTERNAL, 'unknown', exception: $exception);
            return [
                'status' => 200,
                'body' => [
                    'ok' => false,
                    'code' => $failure->code->value,
                    'message' => $this->messageFor($failure->code),
                    'reference' => $failure->referenceId,
                ],
            ];
        }
    }

    /**
     * @return array{
     *     status: int,
     *     body: array{ok: false, code: null, message: string, reference: null}
     * }
     */
    private function httpFailure(int $status, string $message): array
    {
        return [
            'status' => $status,
            'body' => [
                'ok' => false,
                'code' => null,
                'message' => $this->translate($message),
                'reference' => null,
            ],
        ];
    }

    /**
     * @return array{
     *     status: 200,
     *     body: array{ok: false, code: string, message: string, reference: string}
     * }
     */
    private function providerFailure(ConnectionResult $result): array
    {
        $failure = $result->failure;
        if ($failure === null) {
            $failure = $this->errors->failure(ErrorCode::INTERNAL, 'unknown');
        }

        return [
            'status' => 200,
            'body' => [
                'ok' => false,
                'code' => $failure->code->value,
                'message' => $this->messageFor($failure->code),
                'reference' => $failure->referenceId,
            ],
        ];
    }

    private function messageFor(ErrorCode $code): string
    {
        return $this->translate(match ($code) {
            ErrorCode::NOT_CONFIGURED => 'AI provider is not configured.',
            ErrorCode::INVALID_SETTINGS => 'AI provider settings are invalid.',
            ErrorCode::REMOTE_NOT_ALLOWED => 'Remote AI endpoints are not allowed.',
            ErrorCode::UNREACHABLE => 'AI service could not be reached.',
            ErrorCode::TIMEOUT => 'AI service request timed out.',
            ErrorCode::AUTH_FAILED => 'AI service authentication failed.',
            ErrorCode::MODEL_NOT_FOUND => 'Configured AI model was not found.',
            ErrorCode::BAD_RESPONSE => 'AI service returned an unreadable response.',
            ErrorCode::INTERNAL => 'AI operation failed.',
        });
    }

    private function translate(string $message): string
    {
        return function_exists('xl') ? xl($message) : $message;
    }
}
