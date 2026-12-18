<?php

declare(strict_types=1);

if (getenv('OE_SOAP_IT_COMPOSE_PROJECT') !== 'oe-mod-soap-e2e') {
    throw new RuntimeException('AI settings may only be configured in the isolated end-to-end project.');
}

$openEmrRoot = '/var/www/localhost/htdocs/openemr';
$_SERVER['HTTP_HOST'] = 'localhost';
$ignoreAuth = true;
require_once $openEmrRoot . '/interface/globals.php';
require_once $openEmrRoot . '/vendor/autoload.php';

$settings = [
    'oe_mod_soap_ai_provider' => 'openai_compatible',
    'oe_mod_soap_ai_base_url' => 'http://ollama:11434/v1',
    'oe_mod_soap_ai_model' => 'qwen2.5:0.5b',
    'oe_mod_soap_ai_timeout' => '180',
];

foreach ($settings as $name => $value) {
    sqlStatement(
        'INSERT INTO globals (gl_name, gl_index, gl_value) VALUES (?, 0, ?) '
        . 'ON DUPLICATE KEY UPDATE gl_value = VALUES(gl_value)',
        [$name, $value],
    );
}

echo "The e2e stack is configured for its local OpenAI-compatible Ollama provider.\n";
