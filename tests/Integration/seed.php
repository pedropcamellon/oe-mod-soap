<?php

declare(strict_types=1);

if (!in_array(getenv('OE_SOAP_IT_COMPOSE_PROJECT'), ['oe-mod-soap-it', 'oe-mod-soap-e2e'], true)) {
    throw new RuntimeException('Fixtures may only be seeded through an isolated test project.');
}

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
const SOAP_IT_SECOND_PATIENT = 991781002;
const SOAP_IT_NORMAL_ENCOUNTER = 991781101;
const SOAP_IT_HIGH_ENCOUNTER = 991781102;
const SOAP_IT_SECOND_ENCOUNTER = 991781201;
const SOAP_IT_GROUP_A_TITLE = 'SOAP integration test user A';
const SOAP_IT_GROUP_A_VALUE = 'soap_it_user_a';
const SOAP_IT_GROUP_B_TITLE = 'SOAP integration test user B';
const SOAP_IT_GROUP_B_VALUE = 'soap_it_user_b';
const SOAP_IT_GROUP_C_TITLE = 'SOAP integration test user C';
const SOAP_IT_GROUP_C_VALUE = 'soap_it_user_c';

$mode = $argv[1] ?? 'seed';
if (!in_array($mode, ['seed', 'seed-soap-note', 'allow-high', 'deny-high', 'soap-count', 'soap-rows', 'soap-row-ids', 'cleanup-soap', 'log-state', 'log-check'], true)) {
    throw new InvalidArgumentException(
        'Use seed, seed-soap-note, allow-high, deny-high, soap-count, soap-rows, soap-row-ids, cleanup-soap, log-state, or log-check.'
    );
}
if ($mode === 'soap-count') {
    $patient = commandIntArgument(2, SOAP_IT_PATIENT);
    $encounter = commandIntArgument(3, SOAP_IT_NORMAL_ENCOUNTER);
    $formSoap = sqlQuery(
        <<<'SQL'
        SELECT COUNT(*) AS row_count
        FROM form_soap AS fs
        INNER JOIN forms AS f ON f.form_id = fs.id AND f.formdir = 'soap'
        WHERE fs.pid = ? AND f.pid = ? AND f.encounter = ?
        SQL,
        [$patient, $patient, $encounter],
    );
    $formsSoap = sqlQuery(
        "SELECT COUNT(*) AS row_count FROM forms WHERE formdir = 'soap' AND pid = ? AND encounter = ?",
        [$patient, $encounter],
    );
    echo json_encode([
        'form_soap' => (int) ($formSoap['row_count'] ?? 0),
        'forms_soap' => (int) ($formsSoap['row_count'] ?? 0),
    ], JSON_THROW_ON_ERROR) . "\n";
    exit;
}
if ($mode === 'soap-rows') {
    $patient = commandIntArgument(2, SOAP_IT_PATIENT);
    $encounter = commandIntArgument(3, SOAP_IT_NORMAL_ENCOUNTER);
    $rows = sqlStatement(
        <<<'SQL'
        SELECT fs.subjective, fs.objective, fs.assessment, fs.plan
        FROM form_soap AS fs
        INNER JOIN forms AS f ON f.form_id = fs.id AND f.formdir = 'soap'
        WHERE fs.pid = ? AND f.pid = ? AND f.encounter = ?
        ORDER BY fs.id
        SQL,
        [$patient, $patient, $encounter],
    );
    $soapRows = [];
    while ($row = sqlFetchArray($rows)) {
        $soapRows[] = [
            'subjective' => (string) ($row['subjective'] ?? ''),
            'objective' => (string) ($row['objective'] ?? ''),
            'assessment' => (string) ($row['assessment'] ?? ''),
            'plan' => (string) ($row['plan'] ?? ''),
        ];
    }
    echo json_encode($soapRows, JSON_THROW_ON_ERROR) . "\n";
    exit;
}
if ($mode === 'soap-row-ids') {
    $patient = commandIntArgument(2, SOAP_IT_PATIENT);
    $encounter = commandIntArgument(3, SOAP_IT_NORMAL_ENCOUNTER);
    $rows = sqlStatement(
        <<<'SQL'
        SELECT fs.id
        FROM form_soap AS fs
        INNER JOIN forms AS f ON f.form_id = fs.id AND f.formdir = 'soap'
        WHERE fs.pid = ? AND f.pid = ? AND f.encounter = ?
        ORDER BY fs.id
        SQL,
        [$patient, $patient, $encounter],
    );
    $ids = [];
    while ($row = sqlFetchArray($rows)) {
        $ids[] = (int) $row['id'];
    }
    echo json_encode($ids, JSON_THROW_ON_ERROR) . "\n";
    exit;
}
if ($mode === 'cleanup-soap') {
    cleanupSoapRows();
    echo "Synthetic SOAP form rows removed.\n";
    exit;
}
if ($mode === 'seed-soap-note') {
    seedSoapNote();
    echo "Synthetic existing SOAP note seeded.\n";
    exit;
}
if ($mode === 'log-state') {
    $latestLog = sqlQuery('SELECT COALESCE(MAX(id), 0) AS max_id FROM log');
    echo json_encode(['max_log_id' => (int) ($latestLog['max_id'] ?? 0)], JSON_THROW_ON_ERROR) . "\n";
    exit;
}
if ($mode === 'log-check') {
    $marker = $argv[2] ?? '';
    if ($marker === '') {
        throw new InvalidArgumentException('log-check requires a unique marker.');
    }
    $sinceLogId = commandIntArgument(3, 0);
    echo json_encode(checkForMarkerInLogs($marker, $sinceLogId), JSON_THROW_ON_ERROR) . "\n";
    exit;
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
    seedSecondPatientAndEncounter();
    cleanupSoapRows();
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
        VALUES (?, 'Alex', 'Testwell')
        ON DUPLICATE KEY UPDATE fname = VALUES(fname), lname = VALUES(lname), active = 1
        SQL,
        [SOAP_IT_PATIENT],
    );

    seedEncounter(SOAP_IT_NORMAL_ENCOUNTER, 'normal');
    seedEncounter(SOAP_IT_HIGH_ENCOUNTER, 'high');
}

function seedSecondPatientAndEncounter(): void
{
    QueryUtils::sqlStatementThrowException(
        <<<'SQL'
        INSERT INTO patient_data (pid, fname, lname)
        VALUES (?, 'Jordan', 'Mockley')
        ON DUPLICATE KEY UPDATE fname = VALUES(fname), lname = VALUES(lname), active = 1
        SQL,
        [SOAP_IT_SECOND_PATIENT],
    );

    seedEncounterForPatient(SOAP_IT_SECOND_PATIENT, SOAP_IT_SECOND_ENCOUNTER, 'normal');
}

function seedEncounter(int $encounter, string $sensitivity): void
{
    seedEncounterForPatient(SOAP_IT_PATIENT, $encounter, $sensitivity);
}

function seedEncounterForPatient(int $patient, int $encounter, string $sensitivity): void
{
    $providerId = syntheticProviderId();
    $categoryId = syntheticVisitCategoryId();
    $existing = sqlQuery(
        'SELECT id, date FROM form_encounter WHERE pid = ? AND encounter = ? LIMIT 1',
        [$patient, $encounter],
    );
    if (isset($existing['id']) && is_numeric($existing['id'])) {
        QueryUtils::sqlStatementThrowException(
            'UPDATE form_encounter SET sensitivity = ?, date = NOW(), provider_id = ?, pc_catid = ? WHERE id = ?',
            [$sensitivity, $providerId, $categoryId, $existing['id']],
        );
        $encounterRowId = (int) $existing['id'];
        $encounterDate = date('Y-m-d H:i:s');
        ensureSyntheticVisitRegistration($patient, $encounter, $encounterRowId, $encounterDate, $providerId);
        return;
    }

    QueryUtils::sqlStatementThrowException(
        'INSERT INTO form_encounter (date, pid, encounter, sensitivity, provider_id, pc_catid) '
        . 'VALUES (NOW(), ?, ?, ?, ?, ?)',
        [$patient, $encounter, $sensitivity, $providerId, $categoryId],
    );
    $created = sqlQuery(
        'SELECT id, date FROM form_encounter WHERE pid = ? AND encounter = ? LIMIT 1',
        [$patient, $encounter],
    );
    if (!is_numeric($created['id'] ?? null)) {
        throw new RuntimeException('Unable to register the synthetic encounter.');
    }
    ensureSyntheticVisitRegistration(
        $patient,
        $encounter,
        (int) $created['id'],
        is_string($created['date'] ?? null) ? $created['date'] : date('Y-m-d H:i:s'),
        $providerId,
    );
}

function syntheticProviderId(): int
{
    $provider = sqlQuery('SELECT id FROM users WHERE username = ?', [SOAP_IT_USER_A]);
    $providerId = $provider['id'] ?? null;
    if (!is_numeric($providerId) || (int) $providerId < 1) {
        throw new RuntimeException('The synthetic clinician is not registered as an OpenEMR provider.');
    }

    return (int) $providerId;
}

function syntheticVisitCategoryId(): int
{
    $category = sqlQuery(
        'SELECT pc_catid FROM openemr_postcalendar_categories WHERE pc_constant_id = ? LIMIT 1',
        ['office_visit'],
    );
    $categoryId = $category['pc_catid'] ?? null;
    if (!is_numeric($categoryId) || (int) $categoryId < 1) {
        throw new RuntimeException('OpenEMR does not have its office-visit calendar category.');
    }

    return (int) $categoryId;
}

function ensureSyntheticVisitRegistration(
    int $patient,
    int $encounter,
    int $encounterRowId,
    string $encounterDate,
    int $providerId,
): void {
    $registration = sqlQuery(
        "SELECT id FROM forms WHERE pid = ? AND encounter = ? AND formdir = 'newpatient' ORDER BY id LIMIT 1",
        [$patient, $encounter],
    );
    if (is_numeric($registration['id'] ?? null)) {
        QueryUtils::sqlStatementThrowException(
            "UPDATE forms SET date = ?, form_name = 'New Patient Encounter', form_id = ?, user = ?, "
            . "groupname = 'Default', authorized = ?, deleted = 0, therapy_group_id = NULL "
            . "WHERE id = ? AND pid = ? AND encounter = ? AND formdir = 'newpatient'",
            [$encounterDate, $encounterRowId, SOAP_IT_USER_A, $providerId, $registration['id'], $patient, $encounter],
        );
        return;
    }

    (new OpenEMR\Services\FormService())->addForm(
        $encounter,
        'New Patient Encounter',
        $encounterRowId,
        'newpatient',
        $patient,
        $providerId,
        $encounterDate,
        SOAP_IT_USER_A,
        'Default',
        null,
    );
}

function seedSoapNote(): void
{
    $encounterRow = sqlQuery(
        'SELECT id, date FROM form_encounter WHERE pid = ? AND encounter = ? LIMIT 1',
        [SOAP_IT_PATIENT, SOAP_IT_NORMAL_ENCOUNTER],
    );
    if (!is_numeric($encounterRow['id'] ?? null)) {
        throw new RuntimeException('Run the seed command before seeding the synthetic SOAP note.');
    }

    $providerId = syntheticProviderId();
    ensureSyntheticVisitRegistration(
        SOAP_IT_PATIENT,
        SOAP_IT_NORMAL_ENCOUNTER,
        (int) $encounterRow['id'],
        is_string($encounterRow['date'] ?? null) ? $encounterRow['date'] : date('Y-m-d H:i:s'),
        $providerId,
    );

    $existing = sqlQuery(
        <<<'SQL'
        SELECT fs.id
        FROM form_soap AS fs
        INNER JOIN forms AS f ON f.form_id = fs.id AND f.formdir = 'soap'
        WHERE fs.pid = ? AND f.pid = ? AND f.encounter = ?
        ORDER BY fs.id
        LIMIT 1
        SQL,
        [SOAP_IT_PATIENT, SOAP_IT_PATIENT, SOAP_IT_NORMAL_ENCOUNTER],
    );
    if (is_numeric($existing['id'] ?? null)) {
        return;
    }

    require_once '/var/www/localhost/htdocs/openemr/interface/forms/soap/FormSOAP.class.php';
    $form = new FormSOAP();
    $form->set_pid(SOAP_IT_PATIENT);
    $form->set_user(SOAP_IT_USER_A);
    $form->set_date(is_string($encounterRow['date'] ?? null) ? $encounterRow['date'] : date('Y-m-d H:i:s'));
    $form->set_activity(1);
    $form->set_subjective('');
    $form->set_objective('');
    $form->set_assessment('');
    $form->set_plan('');
    $form->setThrowExceptionOnError(true);
    $form->persist();
    $formId = $form->get_id();
    if (!is_numeric($formId) || (int) $formId < 1) {
        throw new RuntimeException('OpenEMR could not persist the synthetic SOAP form.');
    }

    $registeredFormId = (new OpenEMR\Services\FormService())->addForm(
        SOAP_IT_NORMAL_ENCOUNTER,
        'SOAP',
        (int) $formId,
        'soap',
        SOAP_IT_PATIENT,
        $providerId,
        is_string($encounterRow['date'] ?? null) ? $encounterRow['date'] : date('Y-m-d H:i:s'),
        SOAP_IT_USER_A,
        'Default',
        null,
    );
    if (!is_numeric($registeredFormId) || (int) $registeredFormId < 1) {
        throw new RuntimeException('OpenEMR could not register the synthetic SOAP form.');
    }
}

function commandIntArgument(int $position, int $default): int
{
    $argument = $GLOBALS['argv'][$position] ?? null;
    if ($argument === null) {
        return $default;
    }
    if (!is_string($argument) || !preg_match('/^\d+$/', $argument)) {
        throw new InvalidArgumentException('Expected a non-negative integer command argument.');
    }
    return (int) $argument;
}

function cleanupSoapRows(): void
{
    $patients = [SOAP_IT_PATIENT, SOAP_IT_SECOND_PATIENT];
    QueryUtils::sqlStatementThrowException(
        'DELETE FROM form_soap WHERE pid IN (?, ?)',
        $patients,
    );
    QueryUtils::sqlStatementThrowException(
        "DELETE FROM forms WHERE formdir = 'soap' AND pid IN (?, ?)",
        $patients,
    );
}

/**
 * @return array{
 *     marker_found:bool,
 *     encrypted_log_comments_since_id:int,
 *     log_rows_since_id:int,
 *     max_log_id:int,
 *     checked_sources:list<string>
 * }
 */
function checkForMarkerInLogs(string $marker, int $sinceLogId): array
{
    $markerFound = false;
    $checkedSources = [];
    $logs = sqlStatement('SELECT comments, user_notes FROM log');
    while ($row = sqlFetchArray($logs)) {
        foreach (['comments', 'user_notes'] as $column) {
            if (valueContainsMarker($row[$column] ?? null, $marker, $column === 'comments')) {
                $markerFound = true;
            }
        }
    }
    $checkedSources[] = 'log.comments (including base64-decoded comments) and log.user_notes';

    $encrypted = sqlQuery(
        <<<'SQL'
        SELECT COUNT(*) AS row_count
        FROM log_comment_encrypt AS lce
        INNER JOIN log AS l ON l.id = lce.log_id
        WHERE l.id > ? AND lce.encrypt = 'Yes'
        SQL,
        [$sinceLogId],
    );
    $checkedSources[] = 'log_comment_encrypt.encrypt';

    $apiLogs = sqlStatement('SELECT request, request_url, request_body, response FROM api_log');
    while ($row = sqlFetchArray($apiLogs)) {
        foreach (['request', 'request_url', 'request_body', 'response'] as $column) {
            if (valueContainsMarker($row[$column] ?? null, $marker)) {
                $markerFound = true;
            }
        }
    }
    $checkedSources[] = 'api_log request, request_url, request_body, and response';

    $otherLogTables = sqlStatement(
        <<<'SQL'
        SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND (TABLE_NAME LIKE '%log%' OR TABLE_NAME LIKE '%audit%')
          AND COLUMN_NAME IN ('comment', 'comments', 'user_notes', 'notes', 'request', 'request_body', 'response')
          AND TABLE_NAME NOT IN ('log', 'api_log')
        SQL,
    );
    while ($metadata = sqlFetchArray($otherLogTables)) {
        $table = (string) ($metadata['table_name'] ?? '');
        $column = (string) ($metadata['column_name'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $column)) {
            continue;
        }
        $values = sqlStatement("SELECT `$column` AS value FROM `$table`");
        while ($value = sqlFetchArray($values)) {
            if (valueContainsMarker($value['value'] ?? null, $marker, in_array($column, ['comment', 'comments'], true))) {
                $markerFound = true;
            }
        }
        $checkedSources[] = "$table.$column";
    }

    $logState = sqlQuery(
        'SELECT COUNT(*) AS row_count, COALESCE(MAX(id), 0) AS max_id FROM log WHERE id > ?',
        [$sinceLogId],
    );
    return [
        'marker_found' => $markerFound,
        'encrypted_log_comments_since_id' => (int) ($encrypted['row_count'] ?? 0),
        'log_rows_since_id' => (int) ($logState['row_count'] ?? 0),
        'max_log_id' => (int) ($logState['max_id'] ?? 0),
        'checked_sources' => array_values(array_unique($checkedSources)),
    ];
}

function valueContainsMarker(mixed $value, string $marker, bool $isBase64 = false): bool
{
    if (!is_string($value) && !is_numeric($value)) {
        return false;
    }
    $text = (string) $value;
    if (str_contains($text, $marker)) {
        return true;
    }
    if ($isBase64) {
        $decoded = base64_decode($text, true);
        return is_string($decoded) && str_contains($decoded, $marker);
    }
    return false;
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
