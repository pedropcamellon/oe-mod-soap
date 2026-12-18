<?php

declare(strict_types=1);

require_once dirname(__DIR__, 5) . '/globals.php';

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Modules\Soap\AI\ErrorReporter;
use OpenEMR\Modules\Soap\AI\ProviderFactory;
use OpenEMR\Modules\Soap\AI\RefinementProviderInterface;
use OpenEMR\Modules\Soap\AI\SettingsLoader;
use OpenEMR\Modules\Soap\Controller\TestConnectionController;
use OpenEMR\Modules\Soap\Support\Strings;

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$controller = new TestConnectionController(
    static fn(): bool => !empty($session->get('authUserID')),
    static fn(): bool => AclMain::aclCheckCore('admin', 'super'),
    static fn(string $token): bool => CsrfUtils::verifyCsrfToken($token, $session),
    static fn(): RefinementProviderInterface => ProviderFactory::create(SettingsLoader::fromOpenEmr()),
    new ErrorReporter()
);

$token = $_POST['csrf_token_form'] ?? '';
$response = $controller->handle(
    Strings::stringOrEmpty($_SERVER, 'REQUEST_METHOD'),
    is_string($token) ? $token : ''
);

http_response_code($response['status']);
header('Content-Type: application/json; charset=utf-8');
echo json_encode($response['body'], JSON_THROW_ON_ERROR);
