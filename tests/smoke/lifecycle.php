<?php

declare(strict_types=1);

$openEmrRoot = '/var/www/localhost/htdocs/openemr';
$_SERVER['HTTP_HOST'] = 'localhost';
$ignoreAuth = true;
require_once $openEmrRoot . '/interface/globals.php';
require_once $openEmrRoot . '/vendor/autoload.php';
require_once $openEmrRoot . '/interface/modules/zend_modules/module/Installer/src/Installer/Model/InstModuleTable.php';

$moduleListenerPath = $openEmrRoot
    . '/interface/modules/custom_modules/oe-mod-soap/ModuleManagerListener.php';
require_once $moduleListenerPath;

$moduleTable = new Installer\Model\InstModuleTable(new Laminas\ServiceManager\ServiceManager());
$moduleName = 'oe-mod-soap';
$registered = sqlQuery('SELECT mod_id FROM modules WHERE mod_directory = ?', [$moduleName]);
if (is_array($registered)) {
    throw new RuntimeException('Smoke test requires the module to be unregistered before starting.');
}

$moduleId = $moduleTable->register($moduleName, $moduleName . '/index.php', 0, 'custom_modules');
if (!is_numeric($moduleId)) {
    throw new RuntimeException('Core module registration did not return a module id.');
}
$duplicateRegistration = $moduleTable->register($moduleName, $moduleName . '/index.php', 0, 'custom_modules');
if ($duplicateRegistration !== false) {
    throw new RuntimeException('Repeated registration created a duplicate module record.');
}

$modulePath = $openEmrRoot . '/interface/modules/custom_modules/' . $moduleName;
$classLoader = new OpenEMR\Core\ModulesClassLoader($openEmrRoot);
$classLoader->registerNamespaceIfNotExists('OpenEMR\\Modules\\Soap\\', $modulePath . '/src');
$listener = ModuleManagerListener::initListenerSelf();
foreach ([1, 2] as $installAttempt) {
    if (!$moduleTable->installSQL($moduleId, Installer\Model\InstModuleTable::MODULE_TYPE_CUSTOM, $modulePath)) {
        throw new RuntimeException('OpenEMR module SQL installer failed.');
    }
    $moduleTable->updateRegistered($moduleId, '', ['', '', '1.0.1']);
    if ($listener->moduleManagerAction('install', $moduleId) !== 'Success') {
        throw new RuntimeException('Module install callback failed.');
    }
}

$settings = sqlQuery(
    "SELECT COUNT(*) AS row_count FROM mod_soap_settings WHERE setting_key = 'lifecycle_initialized'"
);
if (($settings['row_count'] ?? null) != 1) {
    throw new RuntimeException('Repeated install created missing or duplicate settings.');
}
$acl = new OpenEMR\Gacl\GaclApi();
if (
    !$acl->get_object_section_section_id('SOAP Note Tools', 'soap_tools', 'ACO')
    || !$acl->get_object_id('soap_tools', 'soap_note_refine', 'ACO')
) {
    throw new RuntimeException('Module ACL is not registered after install.');
}

$moduleTable->updateRegistered($moduleId, 'mod_active=1');
$listener->moduleManagerAction('enable', $moduleId);
$activeModule = sqlQuery('SELECT mod_active FROM modules WHERE mod_id = ?', [$moduleId]);
if (($activeModule['mod_active'] ?? null) != 1) {
    throw new RuntimeException('OpenEMR did not enable the module.');
}
require_once $modulePath . '/openemr.bootstrap.php';
if (!isset($bootstrap) || !($bootstrap instanceof OpenEMR\Modules\Soap\Bootstrap)) {
    throw new RuntimeException('The OpenEMR module bootstrap did not execute.');
}
assertLoginPageIsAvailable();
$activeModuleAfterRequest = sqlQuery('SELECT mod_active FROM modules WHERE mod_id = ?', [$moduleId]);
if (($activeModuleAfterRequest['mod_active'] ?? null) != 1) {
    throw new RuntimeException('OpenEMR did not load the enabled module bootstrap.');
}

$moduleTable->updateRegistered($moduleId, 'mod_active=0');
$listener->moduleManagerAction('disable', $moduleId);
$disabledModule = sqlQuery('SELECT mod_active FROM modules WHERE mod_id = ?', [$moduleId]);
if (($disabledModule['mod_active'] ?? null) != 0) {
    throw new RuntimeException('OpenEMR did not disable the module.');
}
assertLoginPageIsAvailable();

$globalProbe = 'oe_mod_soap_ai_smoke_probe_' . bin2hex(random_bytes(5));
sqlStatementThrowException(
    'INSERT INTO globals (gl_name, gl_index, gl_value) VALUES (?, 0, ?)',
    [$globalProbe, 'synthetic']
);
if ($moduleTable->unRegister($moduleId) !== 'success') {
    throw new RuntimeException('OpenEMR did not unregister the module.');
}
$listener->moduleManagerAction('unregister', $moduleId);
$remainingModule = sqlQuery('SELECT mod_id FROM modules WHERE mod_directory = ?', [$moduleName]);
$retainedSettings = sqlQuery(
    "SELECT COUNT(*) AS row_count FROM mod_soap_settings WHERE setting_key = 'lifecycle_initialized'"
);
if (is_array($remainingModule) || ($retainedSettings['row_count'] ?? null) != 1) {
    throw new RuntimeException('Unregister did not retain the expected module-owned settings.');
}
if ($acl->get_object_section_section_id('SOAP Note Tools', 'soap_tools', 'ACO')) {
    throw new RuntimeException('Unregister did not remove the module ACL section.');
}
if (is_array(sqlQuery('SELECT gl_name FROM globals WHERE gl_name = ?', [$globalProbe]))) {
    throw new RuntimeException('Unregister did not remove the module AI globals.');
}

echo "Synthetic module lifecycle smoke test passed; AI globals removed and module table retained.\n";

function assertLoginPageIsAvailable(): void
{
    $connection = curl_init('https://localhost/interface/login/login.php');
    if ($connection === false) {
        throw new RuntimeException('Unable to initialize the OpenEMR availability check.');
    }

    curl_setopt_array($connection, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ]);
    $response = curl_exec($connection);
    $status = curl_getinfo($connection, CURLINFO_RESPONSE_CODE);
    unset($connection);

    if (!is_string($response) || $status !== 200) {
        throw new RuntimeException('OpenEMR login page did not return HTTP 200.');
    }
}
