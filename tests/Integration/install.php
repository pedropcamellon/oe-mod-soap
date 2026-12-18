<?php

declare(strict_types=1);

if (!in_array(getenv('OE_SOAP_IT_COMPOSE_PROJECT'), ['oe-mod-soap-it', 'oe-mod-soap-e2e'], true)) {
    throw new RuntimeException('The module may only be installed through an isolated test project.');
}

$openEmrRoot = '/var/www/localhost/htdocs/openemr';
$_SERVER['HTTP_HOST'] = 'localhost';
$ignoreAuth = true;
require_once $openEmrRoot . '/interface/globals.php';
require_once $openEmrRoot . '/vendor/autoload.php';
require_once $openEmrRoot
    . '/interface/modules/zend_modules/module/Installer/src/Installer/Model/InstModuleTable.php';

$moduleName = 'oe-mod-soap';
$moduleTable = new Installer\Model\InstModuleTable(new Laminas\ServiceManager\ServiceManager());
$module = sqlQuery('SELECT mod_id FROM modules WHERE mod_directory = ?', [$moduleName]);
$moduleId = $module['mod_id'] ?? null;
if (!is_numeric($moduleId)) {
    $moduleId = $moduleTable->register($moduleName, $moduleName . '/index.php', 0, 'custom_modules');
}
if (!is_numeric($moduleId)) {
    throw new RuntimeException('OpenEMR could not register the SOAP module.');
}

$modulePath = $openEmrRoot . '/interface/modules/custom_modules/' . $moduleName;
$classLoader = new OpenEMR\Core\ModulesClassLoader($openEmrRoot);
$classLoader->registerNamespaceIfNotExists('OpenEMR\\Modules\\Soap\\', $modulePath . '/src');
require_once $modulePath . '/ModuleManagerListener.php';
$listener = ModuleManagerListener::initListenerSelf();

if (!$moduleTable->installSQL($moduleId, Installer\Model\InstModuleTable::MODULE_TYPE_CUSTOM, $modulePath)) {
    throw new RuntimeException('OpenEMR module SQL installation failed.');
}
$moduleTable->updateRegistered($moduleId, '', ['', '', '1.0.1']);
if ($listener->moduleManagerAction('install', $moduleId) !== 'Success') {
    throw new RuntimeException('SOAP module installation failed.');
}

$moduleTable->updateRegistered($moduleId, 'mod_active=1');
if ($listener->moduleManagerAction('enable', $moduleId) !== 'Success') {
    throw new RuntimeException('SOAP module enable failed.');
}
$activeModule = sqlQuery('SELECT mod_active FROM modules WHERE mod_id = ?', [$moduleId]);
if (($activeModule['mod_active'] ?? null) != 1) {
    throw new RuntimeException('OpenEMR did not enable the SOAP module.');
}

echo "SOAP module is registered, installed, and enabled.\n";
