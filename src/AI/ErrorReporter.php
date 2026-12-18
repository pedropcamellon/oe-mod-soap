<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

use Closure;
use Throwable;

final class ErrorReporter
{
    /** @var array<string, string> */
    private const MESSAGES = [
        'not_configured' => 'AI provider is not configured.',
        'invalid_settings' => 'AI provider settings are invalid.',
        'remote_not_allowed' => 'Remote AI endpoints are not allowed.',
        'unreachable' => 'AI service could not be reached.',
        'timeout' => 'AI service request timed out.',
        'auth_failed' => 'AI service authentication failed.',
        'model_not_found' => 'Configured AI model was not found.',
        'bad_response' => 'AI service returned an unreadable response.',
        'internal' => 'AI operation failed.',
    ];

    /** @param null|Closure(string, array<string, scalar|null>): void $logger */
    public function __construct(private readonly ?Closure $logger = null)
    {
    }

    public function failure(
        ErrorCode $code,
        string $provider,
        ?int $httpStatus = null,
        ?Throwable $exception = null,
        ?float $latencyMs = null
    ): AIFailure {
        $reference = bin2hex(random_bytes(4));
        $message = self::MESSAGES[$code->value];
        $translated = function_exists('xl') ? xl($message) : $message;
        $metadata = [
            'reference' => $reference,
            'provider' => $provider,
            'code' => $code->value,
            'http_status' => $httpStatus,
            'exception_class' => $exception === null ? null : $exception::class,
            'latency_ms' => $latencyMs === null ? null : (int) round($latencyMs),
        ];

        try {
            if ($this->logger !== null) {
                ($this->logger)('SOAP AI operation failed', $metadata);
            } elseif (class_exists(\OpenEMR\Common\Logging\SystemLogger::class)) {
                (new \OpenEMR\Common\Logging\SystemLogger())->warning('SOAP AI operation failed', $metadata);
            }
        } catch (Throwable) {
        }

        return new AIFailure($code, $translated, $reference);
    }
}
