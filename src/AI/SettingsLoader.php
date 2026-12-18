<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

use OpenEMR\Common\Crypto\CryptoGen;
use OpenEMR\Core\OEGlobalsBag;

final class SettingsLoader
{
    /** @return array<string, mixed> */
    public static function fromOpenEmr(?callable $environmentSource = null): array
    {
        $globals = OEGlobalsBag::getInstance();
        $definitions = AIGlobalConfig::definitions();
        $value = static fn(string $key): mixed => $globals->get($key) ?? $definitions[$key]['default'];

        $apiKey = $value('oe_mod_soap_ai_api_key');
        if (is_string($apiKey) && $apiKey !== '') {
            $apiKey = (new CryptoGen())->decryptStandard($apiKey);
            if ($apiKey === false) {
                $apiKey = "\0invalid-encrypted-setting";
            }
        }

        $allowRemoteValue = $value('oe_mod_soap_ai_allow_remote');
        $allowRemote = match ($allowRemoteValue) {
            true, 1, '1', 'on', 'true' => true,
            false, 0, '0', '', 'off', 'false' => false,
            default => $allowRemoteValue,
        };

        return [
            'provider' => self::providerWithEnvironmentOverride(
                $value('oe_mod_soap_ai_provider'),
                $environmentSource,
            ),
            'base_url' => $value('oe_mod_soap_ai_base_url'),
            'model' => $value('oe_mod_soap_ai_model'),
            'api_key' => $apiKey,
            'timeout' => $value('oe_mod_soap_ai_timeout'),
            'allow_remote' => $allowRemote,
        ];
    }

    public static function providerWithEnvironmentOverride(
        mixed $storedProvider,
        ?callable $environmentSource = null
    ): mixed {
        $environmentSource ??= static fn(string $name): string|false => getenv($name);
        $environmentProvider = $environmentSource('OE_MOD_SOAP_AI_PROVIDER');

        return is_string($environmentProvider) && $environmentProvider !== ''
            ? $environmentProvider
            : $storedProvider;
    }
}
