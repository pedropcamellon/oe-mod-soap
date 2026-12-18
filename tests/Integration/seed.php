<?php

declare(strict_types=1);

$openEmrRoot = '/var/www/localhost/htdocs/openemr';
$_SERVER['HTTP_HOST'] = 'localhost';
$ignoreAuth = true;
require_once $openEmrRoot . '/interface/globals.php';
require_once $openEmrRoot . '/vendor/autoload.php';

use OpenEMR\Common\Acl\AclExtended;
use OpenEMR\Common\Auth\AuthHash;
use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Uuid\UuidRegistry;
use OpenEMR\Gacl\GaclApi;

const SOAP_IT_USER_A = 'soap_it_user_a';
const SOAP_IT_USER_B = 'soap_it_user_b';
const SOAP_IT_USER_C = 'soap_it_user_c';
const SOAP_IT_PASSWORD = 'SoapItTest-2026!';
const SOAP_IT_PATIENT = 991781001;
const SOAP_IT_NORMAL_ENCOUNTER = 991781101;
const SOAP_IT_HIGH_ENCOUNTER = 991781102;
const SOAP_IT_GROUP_A_TITLE = 'SOAP integration test user A';
const SOAP_IT_GROUP_A_VALUE = 'soap_it_user_a';
const SOAP_IT_GROUP_B_TITLE = 'SOAP integration test user B';
const SOAP_IT_GROUP_B_VALUE = 'soap_it_user_b';
const SOAP_IT_GROUP_C_TITLE = 'SOAP integration test user C';
const SOAP_IT_GROUP_C_VALUE = 'soap_it_user_c';

$mode = $argv[1] ?? 'seed';
if (!in_array($mode, ['seed', 'allow-high', 'deny-high'], true)) {
    throw new InvalidArgumentException('Use seed, allow-high, or deny-high.');
}

$gacl = new GaclApi();
$moduleAco = $gacl->get_object_id('soap_tools', 'soap_note_refine', 'ACO');
if (!$moduleAco) {
    throw new RuntimeException('The SOAP module ACL is not registered; install the module first.');
}
$soapFormAcoSpec = getRegistryEntryByDirectory('soap', 'aco_spec')['aco_spec'] ?? null;
if (!is_string($soapFormAcoSpec) || !str_contains($soapFormAcoSpec, '|')) {
    throw new RuntimeException('OpenEMR did not register the SOAP encounter form ACL.');
}
[$soapFormSection, $soapFormObject] = explode('|', $soapFormAcoSpec, 2);
$baseAcos = [
    $moduleAco,
    $gacl->get_object_id($soapFormSection, $soapFormObject, 'ACO'),
    $gacl->get_object_id('sensitivities', 'normal', 'ACO'),
    $gacl->get_object_id('encounters', 'auth_a', 'ACO'),
    $gacl->get_object_id('patients', 'demo', 'ACO'),
];
if (in_array(false, $baseAcos, true)) {
    throw new RuntimeException('One or more OpenEMR ACL objects required for the fixtures are missing.');
}

ob_start();
try {
    seedUser(SOAP_IT_USER_A);
    seedUser(SOAP_IT_USER_B);
    seedUser(SOAP_IT_USER_C);
    seedPatientAndEncounters();
    ensureAclGroup(SOAP_IT_GROUP_A_TITLE, SOAP_IT_GROUP_A_VALUE, $baseAcos);
    ensureAclGroup(SOAP_IT_GROUP_B_TITLE, SOAP_IT_GROUP_B_VALUE, array_slice($baseAcos, 1));
    ensureAclGroup(
        SOAP_IT_GROUP_C_TITLE,
        SOAP_IT_GROUP_C_VALUE,
        [$baseAcos[0], $baseAcos[2], $baseAcos[3], $baseAcos[4]],
    );
    AclExtended::addUserAros(SOAP_IT_USER_A, SOAP_IT_GROUP_A_TITLE);
    AclExtended::addUserAros(SOAP_IT_USER_B, SOAP_IT_GROUP_B_TITLE);
    AclExtended::addUserAros(SOAP_IT_USER_C, SOAP_IT_GROUP_C_TITLE);
    setMockProvider();
    updateHighSensitivity($mode === 'allow-high');
} finally {
    ob_end_clean();
}

echo $mode === 'seed' ? "Synthetic SOAP integration fixtures seeded.\n" : "Synthetic SOAP ACL updated.\n";

function seedUser(string $username): void
{
    $password = SOAP_IT_PASSWORD;
    $user = sqlQuery('SELECT id FROM users WHERE username = ?', [$username]);
    $id = $user['id'] ?? null;
    if (!is_numeric($id)) {
        $uuid = (new UuidRegistry(['table_name' => 'users']))->createUuid();
        $id = QueryUtils::sqlInsert(
            <<<'SQL'
            INSERT INTO users (uuid, username, fname, lname, active, authorized)
            VALUES (?, ?, 'Synthetic SOAP', ?, 1, 1)
            SQL,
            [$uuid, $username, strtoupper(substr($username, -1))],
        );
    } else {
        QueryUtils::sqlStatementThrowException(
            "UPDATE users SET fname = 'Synthetic SOAP', lname = ?, active = 1, authorized = 1 WHERE id = ?",
            [strtoupper(substr($username, -1)), $id],
        );
    }

    QueryUtils::sqlStatementThrowException(
        <<<'SQL'
        INSERT INTO users_secure (id, username, password, last_update_password)
        VALUES (?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE username = VALUES(username), password = VALUES(password), last_update_password = NOW()
        SQL,
        [$id, $username, (new AuthHash())->passwordHash($password)],
    );
    QueryUtils::sqlStatementThrowException(
        <<<'SQL'
        INSERT INTO `groups` (name, user)
        SELECT 'Default', ? WHERE NOT EXISTS (
            SELECT 1 FROM `groups` WHERE user = ? AND name = 'Default'
        )
        SQL,
        [$username, $username],
    );
}

/** @param list<int|string> $acoIds */
function ensureAclGroup(string $groupTitle, string $groupValue, array $acoIds): void
{
    $gacl = new GaclApi();
    if (!$gacl->get_group_id($groupValue, $groupTitle, 'ARO')) {
        AclExtended::aclAdd($groupTitle, $groupValue, 'write', 'Synthetic SOAP integration fixture.');
    }
    $aclIds = $gacl->search_acl(false, false, false, false, $groupTitle, false, false, false, 'write');
    if (!is_array($aclIds) || $aclIds === []) {
        throw new RuntimeException('Unable to find the synthetic SOAP integration ACL.');
    }

    $acl = $gacl->get_acl($aclIds[0]);
    if (!is_array($acl) || !is_array($acl['aco'] ?? null)) {
        throw new RuntimeException('Unable to inspect the synthetic SOAP integration ACL.');
    }
    $missingAcos = [];
    foreach ($acoIds as $acoId) {
        $objectData = $gacl->get_object_data($acoId, 'ACO');
        $object = $objectData[0] ?? null;
        if (!is_array($object) || !isset($object[0], $object[1])) {
            throw new RuntimeException('Unable to resolve an OpenEMR ACL object.');
        }
        $values = $acl['aco'][$object[0]] ?? [];
        if (!is_array($values) || !in_array($object[1], $values, true)) {
            $missingAcos[] = $acoId;
        }
    }
    if ($missingAcos !== []) {
        AclExtended::aclAddAcos($groupTitle, 'write', $missingAcos);
    }
}

function seedPatientAndEncounters(): void
{
    QueryUtils::sqlStatementThrowException(
        <<<'SQL'
        INSERT INTO patient_data (pid, fname, lname)
        VALUES (?, 'Synthetic SOAP', 'Integration Patient')
        ON DUPLICATE KEY UPDATE fname = VALUES(fname), lname = VALUES(lname), active = 1
        SQL,
        [SOAP_IT_PATIENT],
    );

    seedEncounter(SOAP_IT_NORMAL_ENCOUNTER, 'normal');
    seedEncounter(SOAP_IT_HIGH_ENCOUNTER, 'high');
}

function seedEncounter(int $encounter, string $sensitivity): void
{
    $existing = sqlQuery(
        'SELECT id FROM form_encounter WHERE pid = ? AND encounter = ? LIMIT 1',
        [SOAP_IT_PATIENT, $encounter],
    );
    if (isset($existing['id']) && is_numeric($existing['id'])) {
        QueryUtils::sqlStatementThrowException(
            'UPDATE form_encounter SET sensitivity = ?, date = NOW() WHERE id = ?',
            [$sensitivity, $existing['id']],
        );
        return;
    }

    QueryUtils::sqlStatementThrowException(
        'INSERT INTO form_encounter (date, pid, encounter, sensitivity) VALUES (NOW(), ?, ?, ?)',
        [SOAP_IT_PATIENT, $encounter, $sensitivity],
    );
}

function setMockProvider(): void
{
    QueryUtils::sqlStatementThrowException(
        <<<'SQL'
        INSERT INTO globals (gl_name, gl_index, gl_value)
        VALUES ('oe_mod_soap_ai_provider', 0, 'mock')
        ON DUPLICATE KEY UPDATE gl_value = 'mock'
        SQL,
    );
}

function updateHighSensitivity(bool $allowed): void
{
    $gacl = new GaclApi();
    $highAco = $gacl->get_object_id('sensitivities', 'high', 'ACO');
    if (!$highAco) {
        throw new RuntimeException('OpenEMR did not register the high-sensitivity ACL object.');
    }
    if ($allowed) {
        ensureAclGroup(SOAP_IT_GROUP_A_TITLE, SOAP_IT_GROUP_A_VALUE, [$highAco]);
        return;
    }

    $aclIds = $gacl->search_acl(false, false, false, false, SOAP_IT_GROUP_A_TITLE, false, false, false, 'write');
    if (!is_array($aclIds) || $aclIds === []) {
        return;
    }
    $acl = $gacl->get_acl($aclIds[0]);
    $objectData = $gacl->get_object_data($highAco, 'ACO');
    $object = $objectData[0] ?? null;
    if (
        is_array($object)
        && isset($object[0], $object[1])
        && in_array($object[1], $acl['aco'][$object[0]] ?? [], true)
    ) {
        AclExtended::aclRemoveAcos(SOAP_IT_GROUP_A_TITLE, 'write', [$highAco]);
    }
}
