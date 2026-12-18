<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

use GuzzleHttp\ClientInterface;

final class ProviderFactory
{
    /** @param array<string, mixed> $settings */
    public static function create(
        array $settings,
        ?ClientInterface $client = null,
        ?HostResolverInterface $resolver = null,
        ?ErrorReporter $errors = null
    ): RefinementProviderInterface {
        $provider = $settings['provider'] ?? null;
        return match ($provider) {
            'mock' => new MockProvider(),
            'openai_compatible' => new OpenAICompatibleProvider($settings, $client, $resolver, $errors),
            null, '' => new UnavailableProvider(ErrorCode::NOT_CONFIGURED, $errors ?? new ErrorReporter()),
            default => new UnavailableProvider(ErrorCode::INVALID_SETTINGS, $errors ?? new ErrorReporter()),
        };
    }
}
