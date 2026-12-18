<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SoapDraftAccessHttpTest extends TestCase
{
    private const USER_A = 'soap_it_user_a';
    private const USER_B = 'soap_it_user_b';
    private const USER_C = 'soap_it_user_c';
    private const PASSWORD = 'SoapItTest-2026!';
    private const PATIENT = 991781001;
    private const SECOND_PATIENT = 991781002;
    private const NORMAL_ENCOUNTER = 991781101;
    private const HIGH_ENCOUNTER = 991781102;
    private const SECOND_ENCOUNTER = 991781201;

    private string $baseUrl = '';
    private bool $stackAvailable = false;

    /** @var array<string, CurlHandle> */
    private array $sessions = [];

    protected function setUp(): void
    {
        if (!extension_loaded('curl')) {
            $this->markTestSkipped('The PHP cURL extension is required for HTTP integration tests.');
        }

        $baseUrl = getenv('OE_SOAP_IT_BASE_URL');
        if (!is_string($baseUrl) || trim($baseUrl) === '') {
            $this->markTestSkipped('Set OE_SOAP_IT_BASE_URL to run HTTP integration tests.');
        }
        $this->baseUrl = rtrim($baseUrl, '/');

        $probe = curl_init($this->baseUrl . '/interface/login/login.php');
        if ($probe === false) {
            $this->markTestSkipped('The configured OpenEMR stack is not reachable.');
        }
        curl_setopt_array($probe, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $response = curl_exec($probe);
        $status = curl_getinfo($probe, CURLINFO_RESPONSE_CODE);
        unset($probe);
        if (!is_string($response) || $status === 0) {
            $this->markTestSkipped('The configured OpenEMR stack is not reachable.');
        }
        $this->stackAvailable = true;
        $this->runSeedCommand('cleanup-soap');
    }

    protected function tearDown(): void
    {
        $this->sessions = [];
        if ($this->stackAvailable) {
            $this->runSeedCommand('cleanup-soap');
        }
    }

    #[Test]
    public function aUserWithAccessGetsTheDraftPanelAndCanSubmitText(): void
    {
        [$session, $csrfToken] = $this->signIn(self::USER_A);
        $this->openEncounter($session, $csrfToken, self::NORMAL_ENCOUNTER);

        $panel = $this->request($session, 'GET', '/interface/modules/custom_modules/oe-mod-soap/public/draft-panel.php');
        self::assertSame(200, $panel['status']);
        self::assertMatchesRegularExpression('/data-csrf-token="([^"]+)"/', $panel['body']);
        self::assertSame(1, preg_match('/data-csrf-token="([^"]+)"/', $panel['body'], $tokenMatch));
        $panelToken = html_entity_decode($tokenMatch[1], ENT_QUOTES | ENT_HTML5);
        self::assertNotSame('', $panelToken);

        $marker = $this->marker('allowed');
        $response = $this->request($session, 'POST', $this->draftEndpoint(), [
            'input_text' => $marker,
            'csrf_token_form' => $panelToken,
        ]);

        self::assertSame(200, $response['status']);
        $result = json_decode($response['body'], true);
        self::assertIsArray($result);
        self::assertTrue($result['ok'] ?? false);
        self::assertStringContainsString($marker, (string) ($result['draft'] ?? ''));
    }

    #[Test]
    public function theNativeSoapFormLoadsTheModuleScripts(): void
    {
        [$session, $csrfToken] = $this->signIn(self::USER_A);
        $this->openEncounter($session, $csrfToken, self::NORMAL_ENCOUNTER);

        $form = $this->request(
            $session,
            'GET',
            '/interface/patient_file/encounter/load_form.php?formname=soap',
        );

        self::assertSame(200, $form['status']);
        self::assertStringNotContainsString('login_screen.php?error=1', $form['body']);
        self::assertStringContainsString('name="subjective"', $form['body']);
        foreach (['soap-draft-format.js', 'soap-draft-api.js', 'soap-draft-dom.js', 'soap-draft.js'] as $script) {
            self::assertStringContainsString(
                '/interface/modules/custom_modules/oe-mod-soap/public/assets/js/' . $script,
                $form['body'],
            );
        }
    }

    #[Test]
    public function aRefinedDraftCanBeSavedThroughTheNativeSoapFormWithoutAffectingAnotherPatient(): void
    {
        [$session, $csrfToken] = $this->signIn(self::USER_A);
        $this->openEncounter($session, $csrfToken, self::NORMAL_ENCOUNTER);
        $patientTwoBefore = $this->soapCounts(self::SECOND_PATIENT, self::SECOND_ENCOUNTER);

        $form = $this->loadNativeSoapForm($session);
        self::assertSame((string) self::PATIENT, $form['pid']);
        $sections = $this->generateDraft($session, 'native-save');
        $this->saveNativeSoapForm($session, $form, $sections);

        self::assertSame(['form_soap' => 1, 'forms_soap' => 1], $this->soapCounts());
        self::assertSame($patientTwoBefore, $this->soapCounts(self::SECOND_PATIENT, self::SECOND_ENCOUNTER));
        self::assertSame([$sections], $this->soapRows());
    }

    #[Test]
    public function switchingEncounterContextSavesTheDraftForOnlyTheCurrentPatient(): void
    {
        [$session, $csrfToken] = $this->signIn(self::USER_A);
        $this->openEncounter($session, $csrfToken, self::NORMAL_ENCOUNTER);
        $patientOneBefore = $this->soapCounts();
        $patientTwoBefore = $this->soapCounts(self::SECOND_PATIENT, self::SECOND_ENCOUNTER);

        $this->openEncounter($session, $csrfToken, self::SECOND_ENCOUNTER, self::SECOND_PATIENT);
        $form = $this->loadNativeSoapForm($session);
        self::assertSame((string) self::SECOND_PATIENT, $form['pid']);
        $sections = $this->generateDraft($session, 'switch-context');
        $this->saveNativeSoapForm($session, $form, $sections);

        self::assertSame($patientOneBefore, $this->soapCounts());
        self::assertSame(
            ['form_soap' => $patientTwoBefore['form_soap'] + 1, 'forms_soap' => $patientTwoBefore['forms_soap'] + 1],
            $this->soapCounts(self::SECOND_PATIENT, self::SECOND_ENCOUNTER),
        );
        self::assertSame([], $this->soapRows());
        self::assertSame([$sections], $this->soapRows(self::SECOND_PATIENT, self::SECOND_ENCOUNTER));
    }

    #[Test]
    public function aSuccessfulDraftDoesNotLeakInputIntoAuditOrContainerLogs(): void
    {
        [$session, $csrfToken] = $this->signIn(self::USER_A);
        $this->openEncounter($session, $csrfToken, self::NORMAL_ENCOUNTER);
        $logState = json_decode($this->runSeedCommand('log-state'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($logState);
        self::assertIsInt($logState['max_log_id'] ?? null);

        $marker = $this->marker('no-log-leak');
        $panel = $this->request($session, 'GET', '/interface/modules/custom_modules/oe-mod-soap/public/draft-panel.php');
        $panelToken = $this->csrfTokenFromPanel($panel['body']);
        $response = $this->request($session, 'POST', $this->draftEndpoint(), [
            'input_text' => $marker,
            'csrf_token_form' => $panelToken,
        ]);
        self::assertSame(200, $response['status']);
        $draft = json_decode($response['body'], true);
        self::assertIsArray($draft);
        self::assertTrue($draft['ok'] ?? false);
        self::assertStringContainsString($marker, (string) ($draft['draft'] ?? ''));
        $logCheck = json_decode(
            $this->runSeedCommand('log-check', [$marker, (string) $logState['max_log_id']]),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($logCheck);
        self::assertFalse($logCheck['marker_found'] ?? true, 'Audit storage contains the draft input marker.');
        self::assertSame(0, $logCheck['encrypted_log_comments_since_id'] ?? null);
        self::assertGreaterThan(0, $logCheck['log_rows_since_id'] ?? 0);
        self::assertGreaterThan($logState['max_log_id'], $logCheck['max_log_id'] ?? 0);
        self::assertContains(
            'log.comments (including base64-decoded comments) and log.user_notes',
            $logCheck['checked_sources'] ?? [],
        );
        self::assertContains('log_comment_encrypt.encrypt', $logCheck['checked_sources'] ?? []);
        self::assertContains(
            'api_log request, request_url, request_body, and response',
            $logCheck['checked_sources'] ?? [],
        );

        $containerLogs = $this->runComposeCommand(['logs', '--no-color', '--since', '2m', 'openemr']);
        self::assertStringNotContainsString($marker, $containerLogs);
        $fileLogs = $this->runComposeCommand(
            ['exec', '-T', 'openemr', 'grep', '-R', '-F', '--', $marker, '/var/log'],
            [0, 1],
        );
        self::assertStringNotContainsString($marker, $fileLogs);
    }

    #[Test]
    public function generatingADraftDoesNotSaveTheSoapNote(): void
    {
        [$session, $csrfToken] = $this->signIn(self::USER_A);
        $this->openEncounter($session, $csrfToken, self::NORMAL_ENCOUNTER);
        $before = $this->soapCounts();

        $panel = $this->request($session, 'GET', '/interface/modules/custom_modules/oe-mod-soap/public/draft-panel.php');
        self::assertSame(1, preg_match('/data-csrf-token="([^"]+)"/', $panel['body'], $tokenMatch));
        $panelToken = html_entity_decode($tokenMatch[1], ENT_QUOTES | ENT_HTML5);
        $marker = $this->marker('does-not-save');
        $response = $this->request($session, 'POST', $this->draftEndpoint(), [
            'input_text' => $marker,
            'csrf_token_form' => $panelToken,
        ]);

        self::assertSame(200, $response['status']);
        $result = json_decode($response['body'], true);
        self::assertIsArray($result);
        self::assertTrue($result['ok'] ?? false);
        self::assertStringContainsString($marker, (string) ($result['draft'] ?? ''));
        self::assertSame($before, $this->soapCounts(self::PATIENT, self::NORMAL_ENCOUNTER));
    }

    #[Test]
    public function aUserWithoutTheModuleAclIsDenied(): void
    {
        [$session, $csrfToken] = $this->signIn(self::USER_B);
        $this->openEncounter($session, $csrfToken, self::NORMAL_ENCOUNTER);

        $panel = $this->request($session, 'GET', '/interface/modules/custom_modules/oe-mod-soap/public/draft-panel.php');
        $this->assertDeniedPanel($panel);

        $marker = $this->marker('no-module-acl');
        $response = $this->request($session, 'POST', $this->draftEndpoint(), [
            'input_text' => $marker,
            'csrf_token_form' => $csrfToken,
        ]);

        $this->assertDenied($response, $marker);
    }

    #[Test]
    public function aUserWithoutTheSoapFormAclCannotSeeOrSubmitDraftControls(): void
    {
        [$session, $csrfToken] = $this->signIn(self::USER_C);
        $this->openEncounter($session, $csrfToken, self::NORMAL_ENCOUNTER);

        $panel = $this->request($session, 'GET', '/interface/modules/custom_modules/oe-mod-soap/public/draft-panel.php');
        $this->assertDeniedPanel($panel);

        $marker = $this->marker('no-soap-form-acl');
        $response = $this->request($session, 'POST', $this->draftEndpoint(), [
            'input_text' => $marker,
            'csrf_token_form' => $csrfToken,
        ]);
        $this->assertDenied($response, $marker);
    }

    #[Test]
    public function aSignedInUserWithoutPatientOrEncounterContextCannotUseDrafts(): void
    {
        [$session, $csrfToken] = $this->signIn(self::USER_A);
        $this->assertNoContextDeniesDrafts($session, $csrfToken, 'no-patient');

        $this->selectPatientWithoutEncounter($session, $csrfToken);
        $this->assertNoContextDeniesDrafts($session, $csrfToken, 'no-encounter');
    }

    #[Test]
    public function aUserWithoutHighSensitivityPermissionIsDenied(): void
    {
        try {
            $this->setHighSensitivityPermission(true);
            [$session, $csrfToken] = $this->signIn(self::USER_A);
            $this->openEncounter($session, $csrfToken, self::HIGH_ENCOUNTER);
            $this->setHighSensitivityPermission(false);

            $panel = $this->request($session, 'GET', '/interface/modules/custom_modules/oe-mod-soap/public/draft-panel.php');
            self::assertStringContainsString('login_screen.php?error=1', $panel['body']);
            self::assertStringNotContainsString('data-soap-ai="input"', $panel['body']);
            self::assertStringNotContainsString('data-soap-ai="button"', $panel['body']);
            self::assertDoesNotMatchRegularExpression('/data-csrf-token="[^"]+"|csrf_token_form/i', $panel['body']);

            $marker = $this->marker('high-sensitivity');
            $response = $this->request($session, 'POST', $this->draftEndpoint(), [
                'input_text' => $marker,
                'csrf_token_form' => $csrfToken,
            ]);

            $this->assertDenied($response, $marker);
        } finally {
            $this->setHighSensitivityPermission(false);
        }
    }

    #[Test]
    public function missingAndCrossUserCsrfTokensAreDenied(): void
    {
        [$userASession, $userAToken] = $this->signIn(self::USER_A);
        $this->openEncounter($userASession, $userAToken, self::NORMAL_ENCOUNTER);

        $missingTokenMarker = $this->marker('missing-csrf');
        $missingToken = $this->request($userASession, 'POST', $this->draftEndpoint(), [
            'input_text' => $missingTokenMarker,
        ]);
        $this->assertDenied($missingToken, $missingTokenMarker);

        [$userBSession, $userBToken] = $this->signIn(self::USER_B);
        $this->openEncounter($userBSession, $userBToken, self::NORMAL_ENCOUNTER);

        $crossUserTokenMarker = $this->marker('cross-user-csrf');
        $crossUserToken = $this->request($userBSession, 'POST', $this->draftEndpoint(), [
            'input_text' => $crossUserTokenMarker,
            'csrf_token_form' => $userAToken,
        ]);
        $this->assertDenied($crossUserToken, $crossUserTokenMarker);
    }

    #[Test]
    public function anUnsignedRequestIsDenied(): void
    {
        $session = $this->createSession('anonymous');
        $this->request($session, 'GET', '/interface/login/login.php?site=default');
        $panel = $this->request($session, 'GET', '/interface/modules/custom_modules/oe-mod-soap/public/draft-panel.php');
        self::assertStringContainsString('login_screen.php?error=1', $panel['body']);
        self::assertStringNotContainsString('data-soap-ai="input"', $panel['body']);
        self::assertStringNotContainsString('data-soap-ai="button"', $panel['body']);
        self::assertDoesNotMatchRegularExpression('/data-csrf-token="[^"]+"|csrf_token_form/i', $panel['body']);

        $marker = $this->marker('not-signed-in');
        $response = $this->request($session, 'POST', $this->draftEndpoint(), [
            'input_text' => $marker,
            'csrf_token_form' => 'invalid',
        ]);

        $this->assertDenied($response, $marker);
    }

    /**
     * @return array{CurlHandle, string}
     */
    private function signIn(string $username): array
    {
        $session = $this->createSession($username);
        $this->request($session, 'GET', '/interface/login/login.php?site=default');
        $response = $this->request($session, 'POST', '/interface/main/main_screen.php?auth=login&site=default', [
            'authUser' => $username,
            'clearPass' => self::PASSWORD,
            'languageChoice' => '1',
            'new_login_session_management' => '1',
        ]);
        self::assertGreaterThanOrEqual(200, $response['status']);
        self::assertLessThan(400, $response['status'], 'the synthetic user signs in');
        self::assertSame(1, preg_match('/var csrf_token_js = "([0-9a-f]+)"/', $response['body'], $matches));

        return [$session, $matches[1]];
    }

    private function openEncounter(
        CurlHandle $session,
        string $csrfToken,
        int $encounter,
        int $patient = self::PATIENT,
    ): void
    {
        $query = http_build_query([
            'set_pid' => $patient,
            'set_encounter' => $encounter,
            'csrf_token_form' => $csrfToken,
        ]);
        $response = $this->request(
            $session,
            'GET',
            '/interface/patient_file/encounter/encounter_top.php?' . $query
        );
        self::assertSame(200, $response['status'], 'the OpenEMR encounter page sets session context');
        self::assertStringNotContainsString('login_screen.php?error=1', $response['body']);
    }

    private function selectPatientWithoutEncounter(CurlHandle $session, string $csrfToken): void
    {
        $query = http_build_query([
            'set_pid' => self::PATIENT,
            'csrf_token_form' => $csrfToken,
        ]);
        $response = $this->request(
            $session,
            'GET',
            '/interface/patient_file/summary/demographics.php?' . $query
        );
        self::assertSame(
            200,
            $response['status'],
            'the OpenEMR patient page sets patient-only session context: ' . $response['body']
        );
    }

    private function assertNoContextDeniesDrafts(CurlHandle $session, string $csrfToken, string $suffix): void
    {
        $panel = $this->request($session, 'GET', '/interface/modules/custom_modules/oe-mod-soap/public/draft-panel.php');
        self::assertSame(200, $panel['status']);
        self::assertStringContainsString('Open a patient visit to use drafts.', $panel['body']);
        self::assertStringNotContainsString('data-soap-ai="input"', $panel['body']);
        self::assertStringNotContainsString('data-soap-ai="button"', $panel['body']);
        self::assertDoesNotMatchRegularExpression('/data-csrf-token="[^"]+"|csrf_token_form/i', $panel['body']);

        $marker = $this->marker($suffix);
        $response = $this->request($session, 'POST', $this->draftEndpoint(), [
            'input_text' => $marker,
            'csrf_token_form' => $csrfToken,
        ]);
        $this->assertDenied($response, $marker);
    }

    /**
     * @param array{status:int, body:string} $response
     */
    private function assertDeniedPanel(array $response): void
    {
        self::assertSame(200, $response['status']);
        self::assertStringContainsString('Access denied.', $response['body']);
        self::assertStringNotContainsString('data-soap-ai="input"', $response['body']);
        self::assertStringNotContainsString('data-soap-ai="button"', $response['body']);
        self::assertDoesNotMatchRegularExpression('/data-csrf-token="[^"]+"|csrf_token_form/i', $response['body']);
    }

    private function createSession(string $name): CurlHandle
    {
        $session = curl_init();
        self::assertNotFalse($session);
        curl_setopt_array($session, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_COOKIEFILE => '',
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $this->sessions[$name] = $session;
        return $session;
    }

    /**
     * @param array<string, string> $parameters
     * @return array{status:int, body:string}
     */
    private function request(CurlHandle $session, string $method, string $path, array $parameters = []): array
    {
        $options = [CURLOPT_URL => $this->baseUrl . $path];
        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = http_build_query($parameters);
        } else {
            $options[CURLOPT_POST] = false;
            $options[CURLOPT_HTTPGET] = true;
        }
        if (!curl_setopt_array($session, $options)) {
            self::fail('Unable to configure the OpenEMR HTTP request.');
        }

        $body = curl_exec($session);
        if (!is_string($body)) {
            self::fail('OpenEMR HTTP request failed: ' . curl_error($session));
        }

        return [
            'status' => (int) curl_getinfo($session, CURLINFO_RESPONSE_CODE),
            'body' => $body,
        ];
    }

    /**
     * @param array{status:int, body:string} $response
     */
    private function assertDenied(array $response, string $marker): void
    {
        self::assertSame(403, $response['status'], 'HTTP response body: ' . $response['body']);
        self::assertStringContainsString('Access denied.', $response['body']);
        self::assertStringNotContainsString($marker, $response['body']);
    }

    private function setHighSensitivityPermission(bool $allowed): void
    {
        $this->runSeedCommand($allowed ? 'allow-high' : 'deny-high');
    }

    /**
     * @return array{form_soap:int, forms_soap:int}
     */
    private function soapCounts(int $patient = self::PATIENT, int $encounter = self::NORMAL_ENCOUNTER): array
    {
        $counts = json_decode(
            $this->runSeedCommand('soap-count', [(string) $patient, (string) $encounter]),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        if (
            !is_array($counts)
            || !is_int($counts['form_soap'] ?? null)
            || !is_int($counts['forms_soap'] ?? null)
        ) {
            self::fail('The synthetic SOAP row-count command returned invalid JSON.');
        }

        return [
            'form_soap' => $counts['form_soap'],
            'forms_soap' => $counts['forms_soap'],
        ];
    }

    /**
     * @return list<array{subjective:string, objective:string, assessment:string, plan:string}>
     */
    private function soapRows(int $patient = self::PATIENT, int $encounter = self::NORMAL_ENCOUNTER): array
    {
        $rows = json_decode(
            $this->runSeedCommand('soap-rows', [(string) $patient, (string) $encounter]),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($rows);
        return $rows;
    }

    /**
     * @param list<string> $arguments
     */
    private function runSeedCommand(string $command, array $arguments = []): string
    {
        return $this->runComposeCommand([
            'exec',
            '-T',
            '--user',
            'apache',
            'openemr',
            'php',
            '/module-source/tests/Integration/seed.php',
            $command,
            ...$arguments,
        ]);
    }

    /**
     * @param list<string> $arguments
     * @param list<int> $allowedExitCodes
     */
    private function runComposeCommand(array $arguments, array $allowedExitCodes = [0]): string
    {
        $process = proc_open([
            'docker',
            'compose',
            '--project-name',
            'oe-mod-soap-it',
            '--file',
            'compose.yaml',
            '--file',
            'compose.it.yaml',
            ...$arguments,
        ], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
        self::assertIsResource($process, 'Docker Compose must be available to manage the synthetic ACL fixture.');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        self::assertContains(
            $status,
            $allowedExitCodes,
            'Unable to run the synthetic fixture command: ' . $output . $error,
        );

        return (is_string($output) ? $output : '') . (is_string($error) ? $error : '');
    }

    /**
     * @return array{csrf_token:string, id:string, activity:string, pid:string}
     */
    private function loadNativeSoapForm(CurlHandle $session): array
    {
        $response = $this->request(
            $session,
            'GET',
            '/interface/patient_file/encounter/load_form.php?formname=soap',
        );
        self::assertSame(200, $response['status']);
        self::assertStringContainsString('action="/interface/forms/soap/save.php"', $response['body']);

        return [
            'csrf_token' => $this->hiddenValue($response['body'], 'csrf_token_form'),
            'id' => $this->hiddenValue($response['body'], 'id'),
            'activity' => $this->hiddenValue($response['body'], 'activity'),
            'pid' => $this->hiddenValue($response['body'], 'pid'),
        ];
    }

    /**
     * @param array{csrf_token:string, id:string, activity:string, pid:string} $form
     * @param array{subjective:string, objective:string, assessment:string, plan:string} $sections
     */
    private function saveNativeSoapForm(CurlHandle $session, array $form, array $sections): void
    {
        $response = $this->request($session, 'POST', '/interface/forms/soap/save.php', [
            'csrf_token_form' => $form['csrf_token'],
            'subjective' => $sections['subjective'],
            'objective' => $sections['objective'],
            'assessment' => $sections['assessment'],
            'plan' => $sections['plan'],
            'Submit' => '',
            'id' => $form['id'],
            'activity' => $form['activity'],
            'pid' => $form['pid'],
            'process' => 'true',
        ]);
        self::assertSame(200, $response['status'], 'Native SOAP save response: ' . $response['body']);
    }

    /**
     * @return array{subjective:string, objective:string, assessment:string, plan:string}
     */
    private function generateDraft(CurlHandle $session, string $suffix): array
    {
        $panel = $this->request($session, 'GET', '/interface/modules/custom_modules/oe-mod-soap/public/draft-panel.php');
        $panelToken = $this->csrfTokenFromPanel($panel['body']);
        $marker = $this->marker($suffix);
        $response = $this->request($session, 'POST', $this->draftEndpoint(), [
            'input_text' => $marker,
            'csrf_token_form' => $panelToken,
        ]);
        self::assertSame(200, $response['status']);
        $result = json_decode($response['body'], true);
        self::assertIsArray($result);
        self::assertTrue($result['ok'] ?? false);
        self::assertStringContainsString($marker, (string) ($result['draft'] ?? ''));

        $sections = $result['sections'] ?? null;
        self::assertIsArray($sections);
        foreach (['subjective', 'objective', 'assessment', 'plan'] as $name) {
            self::assertIsString($sections[$name] ?? null);
        }
        self::assertStringContainsString($marker, implode("\n", array_values($sections)));

        return [
            'subjective' => $sections['subjective'],
            'objective' => $sections['objective'],
            'assessment' => $sections['assessment'],
            'plan' => $sections['plan'],
        ];
    }

    private function csrfTokenFromPanel(string $body): string
    {
        self::assertSame(1, preg_match('/data-csrf-token="([^"]+)"/', $body, $matches));
        $token = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5);
        self::assertNotSame('', $token);
        return $token;
    }

    private function hiddenValue(string $body, string $name): string
    {
        self::assertSame(
            1,
            preg_match('/name="' . preg_quote($name, '/') . '"\s+value="([^"]*)"/', $body, $matches),
            'The native SOAP form includes the ' . $name . ' field.',
        );
        return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5);
    }

    private function draftEndpoint(): string
    {
        return '/interface/modules/custom_modules/oe-mod-soap/public/draft.php';
    }

    private function marker(string $suffix): string
    {
        return 'synthetic-soap-it-' . $suffix . '-' . bin2hex(random_bytes(5));
    }
}
