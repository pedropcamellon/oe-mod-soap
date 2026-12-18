<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

use OpenEMR\Common\Crypto\CryptoGen;
use OpenEMR\Core\OEGlobalsBag;

final class SettingsLoader
{
    /** @return array<string, mixed> */
    public static function fromOpenEmr(): array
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
            'provider' => $value('oe_mod_soap_ai_provider'),
            'base_url' => $value('oe_mod_soap_ai_base_url'),
            'model' => $value('oe_mod_soap_ai_model'),
            'api_key' => $apiKey,
            'timeout' => $value('oe_mod_soap_ai_timeout'),
            'allow_remote' => $allowRemote,
        ];
    }
}
