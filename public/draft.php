<?php

declare(strict_types=1);

$ignoreAuth = true;
require_once dirname(__DIR__, 4) . '/globals.php';

use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Modules\Soap\AI\ErrorReporter;
use OpenEMR\Modules\Soap\AI\ProviderFactory;
use OpenEMR\Modules\Soap\AI\RefinementProviderInterface;
use OpenEMR\Modules\Soap\AI\SettingsLoader;
use OpenEMR\Modules\Soap\Access\SoapAccessGuard;
use OpenEMR\Modules\Soap\Controller\DraftController;
use OpenEMR\Modules\Soap\Support\Strings;

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$accessGuard = SoapAccessGuard::fromOpenEmr();
$controller = new DraftController(
    static fn(): bool => !empty($session->get('authUserID')),
    static fn() => $accessGuard->check(),
    static fn(string $token): bool => CsrfUtils::verifyCsrfToken($token, $session),
    static fn(): RefinementProviderInterface => ProviderFactory::create(SettingsLoader::fromOpenEmr()),
    new ErrorReporter()
);

$response = $controller->handle(
    Strings::stringOrEmpty($_SERVER, 'REQUEST_METHOD'),
    $_POST
);

http_response_code($response['status']);
header('Content-Type: application/json; charset=utf-8');
echo json_encode($response['body'], JSON_THROW_ON_ERROR);
