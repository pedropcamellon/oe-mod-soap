<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\Controller;

use Closure;
use OpenEMR\Modules\Soap\Access\AccessDecision;
use OpenEMR\Modules\Soap\AI\ErrorCode;
use OpenEMR\Modules\Soap\AI\ErrorReporter;
use OpenEMR\Modules\Soap\AI\RefinementProviderInterface;
use OpenEMR\Modules\Soap\AI\RefinementResult;
use OpenEMR\Modules\Soap\AI\SoapSections;
use Throwable;

final class DraftController
{
    private const MAX_INPUT_LENGTH = 10000;

    /**
     * @param Closure(): bool $hasSession
     * @param Closure(): AccessDecision $checkAccess
     * @param Closure(string): bool $verifyCsrf
     * @param Closure(): RefinementProviderInterface $providerFactory
     */
    public function __construct(
        private readonly Closure $hasSession,
        private readonly Closure $checkAccess,
        private readonly Closure $verifyCsrf,
        private readonly Closure $providerFactory,
        private readonly ErrorReporter $errors
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{
     *     status: int,
     *     body: array{
     *         ok: bool,
     *         draft?: string,
     *         sections?: array{
     *             subjective: string,
     *             objective: string,
     *             assessment: string,
     *             plan: string
     *         },
     *         code?: ?string,
     *         message?: string,
     *         reference?: ?string
     *     }
     * }
     */
    public function handle(string $method, array $input): array
    {
        if (strtoupper($method) !== 'POST') {
            return $this->httpFailure(405, 'Only POST requests are allowed.');
        }

        try {
            if (!(($this->hasSession)())) {
                return $this->httpFailure(403, 'Access denied.');
            }

            $token = $input['csrf_token_form'] ?? '';
            if (!is_string($token) || !(($this->verifyCsrf)($token))) {
                return $this->httpFailure(403, 'Access denied.');
            }

            $decision = ($this->checkAccess)();
            if (!$decision->allowed) {
                return $this->httpFailure($decision->status, 'Access denied.');
            }

            $inputText = $this->readInputText($input);
            if ($inputText === null) {
                return $this->requestFailure(422, 'Enter text to refine.');
            }
            if (mb_strlen($inputText, 'UTF-8') > self::MAX_INPUT_LENGTH) {
                return $this->requestFailure(413, 'Text to refine must be 10,000 characters or fewer.');
            }

            $result = (($this->providerFactory)())->refine($inputText);
            if ($result->isSuccessful()) {
                if ($result->sections === null) {
                    $failure = $this->errors->failure(ErrorCode::BAD_RESPONSE, 'unknown');
                    return $this->errorResponse(
                        $failure->code,
                        $failure->referenceId,
                        $this->messageFor($failure->code)
                    );
                }

                $sections = $result->sections;
                return [
                    'status' => 200,
                    'body' => [
                        'ok' => true,
                        'draft' => $sections->toLabeledText(),
                        'sections' => [
                            'subjective' => $sections->subjective,
                            'objective' => $sections->objective,
                            'assessment' => $sections->assessment,
                            'plan' => $sections->plan,
                        ],
                    ],
                ];
            }

            return $this->providerFailure($result);
        } catch (Throwable $exception) {
            $failure = $this->errors->failure(ErrorCode::INTERNAL, 'unknown', exception: $exception);
            return $this->errorResponse(
                $failure->code,
                $failure->referenceId,
                $this->messageFor($failure->code)
            );
        }
    }

    /** @param array<string, mixed> $input */
    private function readInputText(array $input): ?string
    {
        $inputText = $input['input_text'] ?? '';
        if (!is_string($inputText)) {
            return null;
        }

        $inputText = trim($inputText);
        return $inputText === '' ? null : $inputText;
    }

    /**
     * @return array{
     *     status: 200,
     *     body: array{ok: false, code: string, message: string, reference: string}
     * }
     */
    private function providerFailure(RefinementResult $result): array
    {
        $failure = $result->failure;
        if ($failure === null) {
            $failure = $this->errors->failure(ErrorCode::INTERNAL, 'unknown');
        }

        return $this->errorResponse(
            $failure->code,
            $failure->referenceId,
            $this->messageFor($failure->code)
        );
    }

    /**
     * @return array{
     *     status: int,
     *     body: array{ok: false, code: null, message: string, reference: null}
     * }
     */
    private function requestFailure(int $status, string $message): array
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
    private function errorResponse(ErrorCode $code, string $reference, string $message): array
    {
        return [
            'status' => 200,
            'body' => [
                'ok' => false,
                'code' => $code->value,
                'message' => $message,
                'reference' => $reference,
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
