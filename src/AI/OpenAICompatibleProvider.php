<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use JsonException;
use Psr\Http\Message\ResponseInterface;
use Throwable;

final class OpenAICompatibleProvider implements RefinementProviderInterface
{
    private readonly ClientInterface $client;
    private readonly ErrorReporter $errors;
    private readonly LocalEndpointGuard $guard;

    /**
     * @param array<string, mixed> $settings
     */
    public function __construct(
        private readonly array $settings,
        ?ClientInterface $client = null,
        ?HostResolverInterface $resolver = null,
        ?ErrorReporter $errors = null
    ) {
        $this->client = $client ?? new Client();
        $this->guard = new LocalEndpointGuard($resolver ?? new SystemHostResolver());
        $this->errors = $errors ?? new ErrorReporter();
    }

    public function testConnection(): ConnectionResult
    {
        $result = $this->request('GET', '/models');
        if ($result instanceof AIFailure) {
            return ConnectionResult::failure($result);
        }

        $status = $result->getStatusCode();
        if ($status !== 200) {
            return ConnectionResult::failure(
                $this->reportHttpError($status, null),
                true
            );
        }

        try {
            $data = self::decode((string) $result->getBody())['data'] ?? null;
        } catch (Throwable $exception) {
            return ConnectionResult::failure($this->reportBadResponse($exception, $status), true);
        }
        if (!is_array($data)) {
            return ConnectionResult::failure($this->reportBadResponse(null, $status), true);
        }

        $settings = $this->validatedSettings();
        if ($settings instanceof AIFailure) {
            return ConnectionResult::failure($settings);
        }
        foreach ($data as $model) {
            if (is_array($model) && ($model['id'] ?? null) === $settings->model) {
                return ConnectionResult::success();
            }
        }

        return ConnectionResult::failure(
            $this->errors->failure(ErrorCode::MODEL_NOT_FOUND, 'openai_compatible', $status),
            true
        );
    }

    public function refine(string $noteText): RefinementResult
    {
        $settings = $this->validatedSettings();
        if ($settings instanceof AIFailure) {
            return RefinementResult::failure($settings);
        }

        $result = $this->request('POST', '/chat/completions', [
            'model' => $settings->model,
            'stream' => false,
            'temperature' => 0,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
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
                ['role' => 'user', 'content' => $noteText],
            ],
        ]);
        if ($result instanceof AIFailure) {
            return RefinementResult::failure($result);
        }

        $status = $result->getStatusCode();
        if ($status !== 200) {
            return RefinementResult::failure($this->reportHttpError($status, null));
        }

        try {
            $content = self::decode((string) $result->getBody())['choices'][0]['message']['content'] ?? null;
        } catch (Throwable $exception) {
            return RefinementResult::failure($this->reportBadResponse($exception, $status));
        }
        if (!is_string($content) || trim($content) === '') {
            return RefinementResult::failure($this->reportBadResponse(null, $status));
        }

        try {
            $sectionData = self::decode($content);
        } catch (Throwable $exception) {
            return RefinementResult::failure($this->reportBadResponse($exception, $status));
        }

        $requiredKeys = ['subjective', 'objective', 'assessment', 'plan'];
        $normalizedData = [];
        foreach ($sectionData as $key => $value) {
            $normalizedKey = strtolower((string) $key);
            if (!in_array($normalizedKey, $requiredKeys, true)) {
                continue;
            }
            if (array_key_exists($normalizedKey, $normalizedData)) {
                return RefinementResult::failure($this->reportBadResponse(null, $status));
            }
            $normalizedData[$normalizedKey] = $value;
        }

        foreach ($requiredKeys as $key) {
            if (!array_key_exists($key, $normalizedData) || !is_string($normalizedData[$key])) {
                return RefinementResult::failure($this->reportBadResponse(null, $status));
            }
        }

        $sections = new SoapSections(
            $normalizedData['subjective'],
            $normalizedData['objective'],
            $normalizedData['assessment'],
            $normalizedData['plan']
        );
        if (
            trim($sections->subjective) === ''
            && trim($sections->objective) === ''
            && trim($sections->assessment) === ''
            && trim($sections->plan) === ''
        ) {
            return RefinementResult::failure($this->reportBadResponse(null, $status));
        }

        return RefinementResult::success($sections);
    }

    /**
     * @param array<string, mixed>|null $json
     */
    private function request(string $method, string $path, ?array $json = null): ResponseInterface|AIFailure
    {
        $startedAt = hrtime(true);
        $settings = $this->validatedSettings();
        if ($settings instanceof AIFailure) {
            return $settings;
        }

        try {
            $endpoint = $this->guard->check($settings);
            $headers = ['Accept' => 'application/json'];
            if ($settings->apiKey !== '') {
                $headers['Authorization'] = 'Bearer ' . $settings->apiKey;
            }
            $options = [
                'headers' => $headers,
                'http_errors' => false,
                'allow_redirects' => false,
                'connect_timeout' => min(10, $settings->timeoutSeconds),
                'timeout' => $settings->timeoutSeconds,
            ];
            if ($json !== null) {
                $options['json'] = $json;
                $headers['Content-Type'] = 'application/json';
                $options['headers'] = $headers;
            }
            if (defined('CURLOPT_RESOLVE')) {
                $options['curl'] = [constant('CURLOPT_RESOLVE') => $endpoint->curlResolveEntries()];
            }

            return $this->client->request(
                $method,
                $settings->baseUrl . $path,
                $options
            );
        } catch (AIOperationException $exception) {
            return $this->errors->failure(
                $exception->errorCode,
                'openai_compatible',
                $exception->httpStatus,
                $exception,
                self::elapsedMilliseconds($startedAt)
            );
        } catch (ConnectException $exception) {
            $code = self::isTimeout($exception) ? ErrorCode::TIMEOUT : ErrorCode::UNREACHABLE;
            return $this->errors->failure(
                $code,
                'openai_compatible',
                null,
                $exception,
                self::elapsedMilliseconds($startedAt)
            );
        } catch (RequestException $exception) {
            $status = $exception->getResponse()?->getStatusCode();
            $code = $status === null ? ErrorCode::UNREACHABLE : self::httpErrorCode($status);
            return $this->errors->failure(
                $code,
                'openai_compatible',
                $status,
                $exception,
                self::elapsedMilliseconds($startedAt)
            );
        } catch (Throwable $exception) {
            return $this->errors->failure(
                ErrorCode::INTERNAL,
                'openai_compatible',
                null,
                $exception,
                self::elapsedMilliseconds($startedAt)
            );
        }
    }

    private function validatedSettings(): AISettings|AIFailure
    {
        try {
            return AISettings::fromArray($this->settings);
        } catch (AIOperationException $exception) {
            return $this->errors->failure($exception->errorCode, 'openai_compatible', exception: $exception);
        } catch (Throwable $exception) {
            return $this->errors->failure(ErrorCode::INVALID_SETTINGS, 'openai_compatible', exception: $exception);
        }
    }

    private function reportBadResponse(?Throwable $exception = null, ?int $status = null): AIFailure
    {
        return $this->errors->failure(
            ErrorCode::BAD_RESPONSE,
            'openai_compatible',
            $status,
            $exception
        );
    }

    private function reportHttpError(int $status, ?Throwable $exception): AIFailure
    {
        return $this->errors->failure(
            self::httpErrorCode($status),
            'openai_compatible',
            $status,
            $exception
        );
    }

    private static function httpErrorCode(int $status): ErrorCode
    {
        return match ($status) {
            401, 403 => ErrorCode::AUTH_FAILED,
            404 => ErrorCode::MODEL_NOT_FOUND,
            default => ErrorCode::BAD_RESPONSE,
        };
    }

    private static function isTimeout(ConnectException $exception): bool
    {
        $context = $exception->getHandlerContext();
        return ($context['errno'] ?? null) === 28
            || str_contains(strtolower((string) ($context['error'] ?? '')), 'timed out');
    }

    /** @return array<string, mixed> */
    private static function decode(string $body): array
    {
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new JsonException('Expected an object response.');
        }
        return $decoded;
    }

    private static function elapsedMilliseconds(int $startedAt): float
    {
        return (hrtime(true) - $startedAt) / 1_000_000;
    }
}
