<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

use Throwable;

final readonly class AISettings
{
    private function __construct(
        public string $baseUrl,
        public string $model,
        public string $apiKey,
        public int $timeoutSeconds,
        public bool $allowRemote
    ) {
    }

    /** @param array<string, mixed> $values */
    public static function fromArray(array $values): self
    {
        foreach (['base_url', 'model', 'timeout', 'allow_remote'] as $required) {
            if (!array_key_exists($required, $values) || $values[$required] === null) {
                throw new AIOperationException(ErrorCode::NOT_CONFIGURED);
            }
        }

        $baseUrl = $values['base_url'];
        $model = $values['model'];
        $apiKey = $values['api_key'] ?? '';
        $timeout = $values['timeout'];
        $allowRemote = $values['allow_remote'];

        if (!is_string($baseUrl) || !is_string($model) || !is_string($apiKey)) {
            throw new AIOperationException(ErrorCode::INVALID_SETTINGS);
        }
        $baseUrl = trim($baseUrl);
        $model = trim($model);
        if ($baseUrl === '' || $model === '') {
            throw new AIOperationException(ErrorCode::NOT_CONFIGURED);
        }
        if (
            preg_match('/[\x00-\x20\\\\]/', $baseUrl) === 1
            || preg_match('/[\x00-\x1f\x7f]/', $apiKey) === 1
        ) {
            throw new AIOperationException(ErrorCode::INVALID_SETTINGS);
        }

        try {
            $parts = parse_url($baseUrl);
        } catch (Throwable) {
            $parts = false;
        }
        if (
            !is_array($parts)
            || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || !is_string($parts['host'] ?? null)
            || trim($parts['host']) === ''
            || array_key_exists('user', $parts)
            || array_key_exists('pass', $parts)
            || array_key_exists('query', $parts)
            || array_key_exists('fragment', $parts)
        ) {
            throw new AIOperationException(ErrorCode::INVALID_SETTINGS);
        }

        $port = $parts['port'] ?? null;
        if ($port !== null && $port < 1) {
            throw new AIOperationException(ErrorCode::INVALID_SETTINGS);
        }
        if (
            !(is_int($timeout) || (is_string($timeout) && ctype_digit($timeout)))
            || (int) $timeout < 1
            || (int) $timeout > 300
            || !is_bool($allowRemote)
        ) {
            throw new AIOperationException(ErrorCode::INVALID_SETTINGS);
        }

        return new self(
            rtrim($baseUrl, '/'),
            $model,
            $apiKey,
            (int) $timeout,
            $allowRemote
        );
    }

    /** @return array{scheme:string, host:string, port:int} */
    public function address(): array
    {
        $parts = parse_url($this->baseUrl);
        if (!is_array($parts) || !is_string($parts['host'] ?? null)) {
            throw new AIOperationException(ErrorCode::INVALID_SETTINGS);
        }
        return [
            'scheme' => strtolower((string) $parts['scheme']),
            'host' => trim($parts['host'], '[]'),
            'port' => (int) ($parts['port'] ?? (strtolower((string) $parts['scheme']) === 'https' ? 443 : 80)),
        ];
    }
}
