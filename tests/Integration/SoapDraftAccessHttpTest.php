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
    private const NORMAL_ENCOUNTER = 991781101;
    private const HIGH_ENCOUNTER = 991781102;

    private string $baseUrl = '';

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
    }

    protected function tearDown(): void
    {
        $this->sessions = [];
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

    private function openEncounter(CurlHandle $session, string $csrfToken, int $encounter): void
    {
        $query = http_build_query([
            'set_pid' => self::PATIENT,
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
        $command = [
            'docker',
            'compose',
            '--project-name',
            'oe-mod-soap-it',
            '--file',
            'compose.yaml',
            '--file',
            'compose.it.yaml',
            'exec',
            '-T',
            '--user',
            'apache',
            'openemr',
            'php',
            '/module-source/tests/Integration/seed.php',
            $allowed ? 'allow-high' : 'deny-high',
        ];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
        self::assertIsResource($process, 'Docker Compose must be available to manage the synthetic ACL fixture.');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        self::assertSame(0, $status, 'Unable to update synthetic sensitivity ACL: ' . $output . $error);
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
