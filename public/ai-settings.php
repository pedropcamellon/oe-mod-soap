<?php

declare(strict_types=1);

require_once dirname(__DIR__, 4) . '/globals.php';

use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\OEGlobalsBag;
use OpenEMR\Modules\Soap\Controller\AISettingsController;
use OpenEMR\Modules\Soap\AI\ErrorReporter;

$session = SessionWrapperFactory::getInstance()->getActiveSession();
if (empty($session->get('authUserID')) || !AclMain::aclCheckCore('admin', 'super')) {
    AccessDeniedHelper::denyWithTemplate('ACL check failed for admin/super: SOAP AI settings', xl('SOAP AI settings'));
}

$globals = OEGlobalsBag::getInstance();
$twig = (new TwigContainer(dirname(__DIR__) . '/templates', $globals->getKernel()))->getTwig();
$controller = new AISettingsController($twig, new ErrorReporter());
$webRoot = rtrim((string) $globals->get('webroot'), '/');
$modulePublicPath = '/interface/modules/custom_modules/oe-mod-soap/public';
$assetVersion = rawurlencode((string) $globals->get('v_js_includes'));
echo $controller->render(
    CsrfUtils::collectCsrfToken(session: $session),
    $webRoot . '/interface/super/edit_globals.php',
    $webRoot . $modulePublicPath . '/api/test-connection.php',
    $webRoot . $modulePublicPath . '/assets/js/ai-settings.js?v=' . $assetVersion
);
