<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\Controller;

use OpenEMR\Modules\Soap\AI\ErrorCode;
use OpenEMR\Modules\Soap\AI\ErrorReporter;
use OpenEMR\Modules\Soap\AI\SettingsLoader;
use Throwable;

final class AISettingsController
{
    public function __construct(
        private readonly object $twig,
        private readonly ErrorReporter $errors
    ) {
    }

    public function render(
        string $csrfToken,
        string $configUrl,
        string $testConnectionUrl,
        string $scriptUrl
    ): string
    {
        $settingsError = null;
        try {
            $settings = SettingsLoader::fromOpenEmr();
        } catch (Throwable $exception) {
            $settingsError = $this->errors->failure(ErrorCode::INTERNAL, 'unknown', exception: $exception);
            $settings = [];
        }

        $rendered = call_user_func([$this->twig, 'render'], 'ai-settings.html.twig', [
            'provider' => is_string($settings['provider'] ?? null) ? $settings['provider'] : '',
            'model' => is_string($settings['model'] ?? null) ? $settings['model'] : '',
            'csrfToken' => $csrfToken,
            'configUrl' => $configUrl,
            'testConnectionUrl' => $testConnectionUrl,
            'scriptUrl' => $scriptUrl,
            'settingsError' => $settingsError,
        ]);

        return is_string($rendered) ? $rendered : '';
    }
}
