<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

use OpenEMR\Services\Globals\GlobalSetting;

final class AIGlobalConfig
{
    /**
     * @return array<string, array{title:string, type:string, default:string, description:string}>
     */
    public static function definitions(): array
    {
        return [
            'oe_mod_soap_ai_provider' => [
                'title' => 'Provider (openai_compatible or mock)',
                'type' => GlobalSetting::DATA_TYPE_TEXT,
                'default' => 'openai_compatible',
                'description' => 'Select openai_compatible or mock.',
            ],
            'oe_mod_soap_ai_base_url' => [
                'title' => 'Base URL',
                'type' => GlobalSetting::DATA_TYPE_TEXT,
                'default' => 'http://ollama:11434/v1',
                'description' => 'OpenAI-compatible API base URL.',
            ],
            'oe_mod_soap_ai_model' => [
                'title' => 'Model',
                'type' => GlobalSetting::DATA_TYPE_TEXT,
                'default' => 'qwen2.5:0.5b',
                'description' => 'Configured model identifier.',
            ],
            'oe_mod_soap_ai_api_key' => [
                'title' => 'API key',
                'type' => GlobalSetting::DATA_TYPE_ENCRYPTED,
                'default' => '',
                'description' => 'Optional API key for the configured provider.',
            ],
            'oe_mod_soap_ai_timeout' => [
                'title' => 'Request timeout (seconds)',
                'type' => GlobalSetting::DATA_TYPE_NUMBER,
                'default' => '60',
                'description' => 'Request timeout from 1 to 300 seconds.',
            ],
            'oe_mod_soap_ai_allow_remote' => [
                'title' => 'Allow remote AI endpoints',
                'type' => GlobalSetting::DATA_TYPE_BOOL,
                'default' => '',
                'description' => 'Allow sending note text to endpoints outside loopback/private networks.',
            ],
        ];
    }
}
