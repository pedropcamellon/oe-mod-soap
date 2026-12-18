<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\Controller;

use OpenEMR\Modules\Soap\AI\ErrorCode;
use OpenEMR\Modules\Soap\AI\ErrorReporter;
use OpenEMR\Modules\Soap\AI\SettingsLoader;
use OpenEMR\Modules\Soap\Support\Strings;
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
            'provider' => Strings::stringOrEmpty($settings, 'provider'),
            'model' => Strings::stringOrEmpty($settings, 'model'),
            'csrfToken' => $csrfToken,
            'configUrl' => $configUrl,
            'testConnectionUrl' => $testConnectionUrl,
            'scriptUrl' => $scriptUrl,
            'settingsError' => $settingsError,
        ]);

        return is_string($rendered) ? $rendered : '';
    }
}
