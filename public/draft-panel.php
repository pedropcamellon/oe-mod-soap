<?php

declare(strict_types=1);

require_once dirname(__DIR__, 4) . '/globals.php';

use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\OEGlobalsBag;
use OpenEMR\Modules\Soap\Access\SoapAccessGuard;
use OpenEMR\Modules\Soap\Controller\DraftPanelController;
use OpenEMR\Modules\Soap\Support\Strings;

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$globals = OEGlobalsBag::getInstance();
$twig = (new TwigContainer(dirname(__DIR__) . '/templates', $globals->getKernel()))->getTwig();
$webRoot = rtrim((string) $globals->get('webroot'), '/');
$modulePublicPath = '/interface/modules/custom_modules/oe-mod-soap/public';
$accessGuard = SoapAccessGuard::fromOpenEmr();
$controller = new DraftPanelController(
    static fn(): bool => !empty($session->get('authUserID')),
    static fn() => $accessGuard->check(),
    static fn(): string => CsrfUtils::collectCsrfToken(session: $session),
    static fn(): string => $webRoot . $modulePublicPath . '/draft.php',
    $twig
);
$response = $controller->handle(
    Strings::stringOrEmpty($_SERVER, 'REQUEST_METHOD')
);

http_response_code($response['status']);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
echo $response['body'];
