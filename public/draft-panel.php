<?php

declare(strict_types=1);

require_once dirname(__DIR__, 4) . '/globals.php';

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\OEGlobalsBag;
use OpenEMR\Modules\Soap\Controller\DraftPanelController;

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$globals = OEGlobalsBag::getInstance();
$twig = (new TwigContainer(dirname(__DIR__) . '/templates', $globals->getKernel()))->getTwig();
$webRoot = rtrim((string) $globals->get('webroot'), '/');
$modulePublicPath = '/interface/modules/custom_modules/oe-mod-soap/public';

$controller = new DraftPanelController(
    static fn(): bool => !empty($session->get('authUserID')),
    static fn(): bool => AclMain::aclCheckCore('encounters', 'notes')
        || AclMain::aclCheckCore('encounters', 'notes_a'),
    $twig
);
$response = $controller->handle(
    is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : '',
    CsrfUtils::collectCsrfToken(session: $session),
    $webRoot . $modulePublicPath . '/draft.php'
);

http_response_code($response['status']);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
echo $response['body'];
