#!/usr/bin/env php
<?php

declare(strict_types=1);

use OpenEMR\Modules\Soap\AI\ErrorCode;
use OpenEMR\Modules\Soap\AI\ErrorReporter;
use OpenEMR\Modules\Soap\AI\ProviderFactory;
use OpenEMR\Modules\Soap\AI\SettingsLoader;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$openEmrRoot = getenv('OPENEMR_ROOT') ?: '/var/www/localhost/htdocs/openemr';
$_GET['site'] = 'default';
$_SERVER['HTTP_HOST'] ??= 'localhost';
$ignoreAuth = true;
$reporter = null;

try {
    require_once $openEmrRoot . '/interface/globals.php';
    /** @var \OpenEMR\Core\ModulesClassLoader $classLoader */
    $classLoader ??= new \OpenEMR\Core\ModulesClassLoader($openEmrRoot);
    $classLoader->registerNamespaceIfNotExists(
        'OpenEMR\\Modules\\Soap\\',
        dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src'
    );
    $reporter = new ErrorReporter();

    $settings = SettingsLoader::fromOpenEmr();
    $providerName = match ($settings['provider'] ?? null) {
        'mock', 'openai_compatible' => $settings['provider'],
        default => 'unconfigured',
    };
    $provider = ProviderFactory::create($settings);
    $connection = $provider->testConnection();

    echo 'Provider: ' . $providerName . PHP_EOL;
    echo 'Reachable: ' . ($connection->reachable ? 'yes' : 'no') . PHP_EOL;
    echo 'Model available: ' . ($connection->modelAvailable ? 'yes' : 'no') . PHP_EOL;
    if (!$connection->isSuccessful()) {
        $failure = $connection->failure;
        echo $failure?->message ?? 'AI operation failed.';
        echo ' Reference: ' . ($failure?->referenceId ?? 'unavailable') . PHP_EOL;
        exit(1);
    }

    if (in_array('--refine-sample', $argv, true)) {
        $startedAt = hrtime(true);
        $refinement = $provider->refine(
            'Subjective: Synthetic sample note describes mild discomfort. No fever. Objective: No acute distress.'
        );
        $latencyMs = (hrtime(true) - $startedAt) / 1_000_000;
        if (!$refinement->isSuccessful()) {
            $failure = $refinement->failure;
            echo $failure?->message ?? 'AI operation failed.';
            echo ' Reference: ' . ($failure?->referenceId ?? 'unavailable') . PHP_EOL;
            exit(1);
        }
        echo 'Synthetic sample refinement: success' . PHP_EOL;
        echo 'Output length (bytes): ' . strlen($refinement->text ?? '') . PHP_EOL;
        echo 'Latency: ' . number_format($latencyMs, 1) . ' ms' . PHP_EOL;
    }
    exit(0);
} catch (Throwable $exception) {
    if (!$reporter instanceof ErrorReporter && class_exists(ErrorReporter::class)) {
        $reporter = new ErrorReporter();
    }
    if ($reporter instanceof ErrorReporter) {
        $failure = $reporter->failure(ErrorCode::INTERNAL, 'cli', exception: $exception);
        echo $failure->message . ' Reference: ' . $failure->referenceId . PHP_EOL;
        echo 'Run this check as the OpenEMR apache user.' . PHP_EOL;
        exit(1);
    }

    $reference = bin2hex(random_bytes(4));
    error_log(json_encode([
        'reference' => $reference,
        'provider' => 'cli',
        'code' => 'internal',
        'http_status' => null,
        'exception_class' => $exception::class,
        'latency_ms' => null,
    ], JSON_UNESCAPED_SLASHES) ?: 'SOAP AI CLI bootstrap failed');
    echo 'AI operation failed. Reference: ' . $reference . PHP_EOL;
    echo 'Run this check as the OpenEMR apache user.' . PHP_EOL;
    exit(1);
}
