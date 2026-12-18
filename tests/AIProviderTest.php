<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use OpenEMR\Modules\Soap\AI\ErrorCode;
use OpenEMR\Modules\Soap\AI\ErrorReporter;
use OpenEMR\Modules\Soap\AI\MockProvider;
use OpenEMR\Modules\Soap\AI\OpenAICompatibleProvider;
use OpenEMR\Modules\Soap\AI\ProviderFactory;
use OpenEMR\Modules\Soap\AI\RefinementResult;
use OpenEMR\Modules\Soap\AI\SoapSections;
use PHPUnit\Framework\TestCase;

final class AIProviderTest extends TestCase
{
    public function testSuccessfulModelCheckAndRefinement(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, [], '{"data":[{"id":"qwen2.5:0.5b"}]}'),
            new Response(
                200,
                [],
                '{"choices":[{"message":{"content":"{\"subjective\":\"The patient reports mild discomfort and no fever.\",\"objective\":\"\",\"assessment\":\"\",\"plan\":\"\"}"}}]}'
            ),
        ]));
        $stack->push(Middleware::history($history));
        $provider = new OpenAICompatibleProvider(
            $this->settings(['api_key' => 'test-key']),
            new Client(['handler' => $stack]),
            new FixedHostResolver(['172.18.0.2'])
        );

        self::assertTrue($provider->testConnection()->isSuccessful());
        $result = $provider->refine('Synthetic note: mild discomfort. No fever.');

        $expectedSections = new SoapSections(
            'The patient reports mild discomfort and no fever.',
            '',
            '',
            ''
        );
        self::assertEquals($expectedSections, $result->sections);
        self::assertSame($expectedSections->toLabeledText(), $result->text);
        self::assertSame('Bearer test-key', $history[1]['request']->getHeaderLine('Authorization'));
        $payload = json_decode((string) $history[1]['request']->getBody(), true);
        self::assertSame(0, $payload['temperature']);
        self::assertFalse($payload['stream']);
        self::assertSame(['type' => 'json_object'], $payload['response_format']);
        self::assertSame([
            [
                'role' => 'system',
                'content' => implode("\n", [
                    'Rewrite the clinician\'s shorthand or transcript as clear, professional clinical prose in third person (for example, "The patient reports...").',
                    'Preserve every stated fact and negative; do not omit, add, infer, or interpret facts, diagnoses, medications, doses, or billing codes. Keep side, size, dose, duration, and negatives exactly as stated. Expand abbreviations only when their meaning is certain.',
                    'Put each fact in exactly one section:',
                    '- subjective: what the patient reports (symptoms, onset, duration, triggers, history, current medicines they take, and denials).',
                    '- objective: what the clinician observed or measured at this visit (vitals, exam findings, and results already available). Planned tests are not results.',
                    '- assessment: the clinician\'s stated impression or differential, only if the input states one.',
                    '- plan: orders, treatments, medication changes, referrals, and follow-up.',
                    'Never invent an assessment or plan.',
                    'Always return exactly one JSON object with all four keys exactly once: "subjective", "objective", "assessment", and "plan". Each value must be a string; use an empty string when a section has no facts.',
                    'Return exactly this four-key JSON structure, replacing only values supported by the input: {"subjective":"","objective":"","assessment":"","plan":""}. Never remove a key; leave its value as "" when there are no facts for that section.',
                    'Return only valid JSON with no Markdown or extra text.',
                ]),
            ],
            [
                'role' => 'user',
                'content' => 'pt says knee hurts for 2 weeks worse walking. no trauma. swelling sometimes. taking ibuprofen. exam: mild effusion R knee, ROM full. likely OA vs strain. plan xray, continue ibuprofen, f/u 2 wks.',
            ],
            [
                'role' => 'assistant',
                'content' => '{"subjective":"The patient reports two weeks of knee pain, worsened by walking, with intermittent swelling. They deny preceding trauma. They report taking ibuprofen.","objective":"Mild effusion of the right knee. Full range of motion.","assessment":"Likely osteoarthritis versus strain.","plan":"Order a knee X-ray. Continue ibuprofen. Follow up in 2 weeks."}',
            ],
            [
                'role' => 'user',
                'content' => 'Subjective: Synthetic sample note describes mild discomfort. No fever. Objective: No acute distress.',
            ],
            [
                'role' => 'assistant',
                'content' => '{"subjective":"The patient reports mild discomfort and denies fever.","objective":"No acute distress.","assessment":"","plan":""}',
            ],
            [
                'role' => 'user',
                'content' => 'Synthetic note: mild discomfort. No fever.',
            ],
        ], $payload['messages']);
        self::assertSame(['ollama:11434:172.18.0.2'], $history[0]['options']['curl'][CURLOPT_RESOLVE] ?? []);
    }

    public function testSoapSectionsAlwaysIncludeLabelsInOrderWithBlankLines(): void
    {
        self::assertSame(
            "Subjective: S text\n\nObjective: O text\n\nAssessment: A text\n\nPlan: P text",
            (new SoapSections('S text', 'O text', 'A text', 'P text'))->toLabeledText()
        );
        self::assertSame(
            "Subjective: S text\n\nObjective:\n\nAssessment:\n\nPlan: P text",
            (new SoapSections('S text', '', '', 'P text'))->toLabeledText()
        );
    }

    public function testSectionKeysAreCaseInsensitiveAndExtraKeysAreIgnored(): void
    {
        $sectionContent = json_encode([
            'Subjective' => 'Synthetic patient report.',
            'OBJECTIVE' => 'Synthetic exam observation.',
            'Assessment' => '',
            'PLAN' => '',
            'extra' => ['ignored' => true],
        ], JSON_THROW_ON_ERROR);
        $responseBody = json_encode([
            'choices' => [
                ['message' => ['content' => $sectionContent]],
            ],
        ], JSON_THROW_ON_ERROR);

        $result = $this->provider([new Response(200, [], $responseBody)])
            ->refine('Synthetic input.');

        self::assertTrue($result->isSuccessful());
        self::assertEquals(
            new SoapSections('Synthetic patient report.', 'Synthetic exam observation.', '', ''),
            $result->sections
        );
    }

    public function testAuthFailureAndMissingModelMapToKnownErrors(): void
    {
        $authProvider = $this->provider([new Response(401, [], 'private auth body')]);
        $auth = $authProvider->testConnection();
        self::assertSame(ErrorCode::AUTH_FAILED, $auth->failure?->code);
        self::assertTrue($auth->reachable);
        self::assertFalse($auth->modelAvailable);

        $missingProvider = $this->provider([new Response(200, [], '{"data":[]}')]);
        $missing = $missingProvider->testConnection();
        self::assertSame(ErrorCode::MODEL_NOT_FOUND, $missing->failure?->code);
        self::assertTrue($missing->reachable);
    }

    public function testNotFoundModelResponseMapsToModelNotFound(): void
    {
        $provider = $this->provider([new Response(404, [], 'model not found')]);
        self::assertSame(ErrorCode::MODEL_NOT_FOUND, $provider->testConnection()->failure?->code);
    }

    public function testTimeoutAndConnectionFailureAreCategorized(): void
    {
        foreach (
            [
                [['errno' => 28], ErrorCode::TIMEOUT],
                [[], ErrorCode::UNREACHABLE],
            ] as [$context, $expected]
        ) {
            $provider = $this->provider([
                new ConnectException(
                    'Synthetic secret in exception: https://example.invalid/key',
                    new Request('GET', 'http://ollama:11434/v1/models'),
                    null,
                    $context
                ),
            ]);
            self::assertSame($expected, $provider->testConnection()->failure?->code);
        }
    }

    public function testInvalidJsonAndMissingContentAreBadResponses(): void
    {
        self::assertSame(
            ErrorCode::BAD_RESPONSE,
            $this->provider([new Response(200, [], 'not-json')])->testConnection()->failure?->code
        );
        self::assertSame(
            ErrorCode::BAD_RESPONSE,
            $this->provider([new Response(200, [], '{"choices":[]}')])
                ->refine('Synthetic note.')
                ->failure?->code
        );
    }

    public function testInvalidSectionJsonAndSchemasAreBadResponses(): void
    {
        $invalidSections = [
            'not-json',
            json_encode([
                'subjective' => 'Synthetic fact.',
                'objective' => '',
                'assessment' => '',
            ], JSON_THROW_ON_ERROR),
            json_encode([
                'subjective' => 42,
                'objective' => '',
                'assessment' => '',
                'plan' => '',
            ], JSON_THROW_ON_ERROR),
            json_encode([
                'subjective' => '',
                'objective' => '',
                'assessment' => '',
                'plan' => '',
            ], JSON_THROW_ON_ERROR),
        ];

        foreach ($invalidSections as $sectionContent) {
            $responseBody = json_encode([
                'choices' => [
                    ['message' => ['content' => $sectionContent]],
                ],
            ], JSON_THROW_ON_ERROR);
            $result = $this->provider([new Response(200, [], $responseBody)])
                ->refine('Synthetic input.');

            self::assertSame(ErrorCode::BAD_RESPONSE, $result->failure?->code);
            self::assertNull($result->sections);
            self::assertNull($result->text);
        }
    }

    public function testInvalidSettingsAndRemoteTargetsFailBeforeRequest(): void
    {
        $queue = new MockHandler([new Response(200, [], '{}')]);
        $resolver = new FixedHostResolver(['172.18.0.2']);
        $provider = new OpenAICompatibleProvider(
            $this->settings(['timeout' => 0]),
            new Client(['handler' => $queue]),
            $resolver
        );
        self::assertSame(ErrorCode::INVALID_SETTINGS, $provider->testConnection()->failure?->code);
        self::assertSame(1, $queue->count());

        $remoteQueue = new MockHandler([new Response(200, [], '{}')]);
        $remoteProvider = new OpenAICompatibleProvider(
            $this->settings(),
            new Client(['handler' => $remoteQueue]),
            new FixedHostResolver(['8.8.8.8'])
        );
        self::assertSame(ErrorCode::REMOTE_NOT_ALLOWED, $remoteProvider->testConnection()->failure?->code);
        self::assertSame(1, $remoteQueue->count());
    }

    public function testFailureTextAndLogsDoNotLeakSecretsOrResponseContent(): void
    {
        $logs = [];
        $reporter = new ErrorReporter(static function (string $message, array $metadata) use (&$logs): void {
            $logs[] = [$message, $metadata];
        });
        $provider = new OpenAICompatibleProvider(
            $this->settings(['api_key' => 'private-api-key']),
            new Client(['handler' => new MockHandler([
                new Response(500, [], 'sensitive response text and patient note'),
            ])]),
            new FixedHostResolver(['172.18.0.2']),
            $reporter
        );
        $result = $provider->refine('Synthetic note body.');

        self::assertInstanceOf(RefinementResult::class, $result);
        self::assertFalse($result->isSuccessful());
        self::assertSame(ErrorCode::BAD_RESPONSE, $result->failure?->code);
        self::assertNotSame('', $result->failure?->referenceId);
        foreach (['private-api-key', 'sensitive response text', 'patient note', 'ollama:11434'] as $secret) {
            self::assertStringNotContainsString($secret, $result->failure?->message ?? '');
            self::assertStringNotContainsString($secret, json_encode($logs) ?: '');
        }
        self::assertSame(500, $logs[0][1]['http_status']);
        self::assertSame('openai_compatible', $logs[0][1]['provider']);
        self::assertSame($result->failure?->referenceId, $logs[0][1]['reference']);
        self::assertArrayNotHasKey('exception', $logs[0][1]);
    }

    public function testMockProviderKeepsInputSubjectiveAndFillsAllSectionsDeterministically(): void
    {
        $provider = ProviderFactory::create(['provider' => 'mock']);
        self::assertInstanceOf(MockProvider::class, $provider);
        self::assertTrue($provider->testConnection()->isSuccessful());
        $result = $provider->refine("  Synthetic   note.\nNo fever.  ");

        self::assertEquals(
            new SoapSections(
                "Synthetic note.\nNo fever.",
                'Mock objective.',
                'Mock assessment.',
                'Mock plan.'
            ),
            $result->sections
        );
        self::assertSame(
            "Subjective: Synthetic note.\nNo fever.\n\n"
                . "Objective: Mock objective.\n\n"
                . "Assessment: Mock assessment.\n\n"
                . "Plan: Mock plan.",
            $result->text
        );

        self::assertSame(
            ErrorCode::NOT_CONFIGURED,
            ProviderFactory::create([])->testConnection()->failure?->code
        );
    }

    /** @param list<Response|Throwable> $responses */
    private function provider(array $responses): OpenAICompatibleProvider
    {
        return new OpenAICompatibleProvider(
            $this->settings(),
            new Client(['handler' => new MockHandler($responses)]),
            new FixedHostResolver(['172.18.0.2'])
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private function settings(array $overrides = []): array
    {
        return array_replace([
            'base_url' => 'http://ollama:11434/v1',
            'model' => 'qwen2.5:0.5b',
            'api_key' => '',
            'timeout' => 60,
            'allow_remote' => false,
        ], $overrides);
    }
}
