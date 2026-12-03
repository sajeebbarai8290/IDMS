<?php

namespace App\Modules\Ai\Adapters;

use App\Modules\Ai\Contracts\AiProviderInterface;
use App\Modules\Ai\Exceptions\AiProviderException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Integration adapter for an approved Government-Hosted LLM Gateway (e.g., BCC National Data Center).
 * Fail-closed when unconfigured; enforces timeouts, retries, and rate-limit error mapping.
 */
class GovernmentHostedLlmAdapter implements AiProviderInterface
{
    public function getProviderName(): string
    {
        return 'gov_llm_gateway';
    }

    public function getModelName(): string
    {
        return (string) config('services.ai.model_name', 'bcc-sovereign-llm-v1');
    }

    public function getModelVersion(): string
    {
        return (string) config('services.ai.model_version', '1.0.0');
    }

    public function isExternal(): bool
    {
        return false;
    }

    public function healthCheck(): array
    {
        $configured = !empty(config('services.ai.gov_gateway_url')) && !empty(config('services.ai.gov_gateway_token'));

        return [
            'provider' => $this->getProviderName(),
            'model_name' => $this->getModelName(),
            'model_version' => $this->getModelVersion(),
            'is_external' => false,
            'status' => $configured ? 'CONFIGURED' : 'NOT_CONFIGURED',
            'residency' => 'BD_NATIONAL_DATA_CENTER',
        ];
    }

    public function synthesizeNarrative(array $sanitizedContext, string $reportType, string $language): array
    {
        $response = $this->postToGateway('/v1/synthesize-report', [
            'report_type' => $reportType,
            'language' => $language,
            'context' => $sanitizedContext,
            'governance' => ['zero_pii' => true, 'advisory_only' => true],
        ]);

        return [
            'summary_en' => (string) ($response['summary_en'] ?? 'Summary unavailable from government LLM gateway.'),
            'summary_bn' => (string) ($response['summary_bn'] ?? 'সরকারি এলএলএম গেটওয়ে থেকে সারসংক্ষেপ পাওয়া যায়নি।'),
            'observations_en' => is_array($response['observations_en'] ?? null) ? $response['observations_en'] : [],
            'observations_bn' => is_array($response['observations_bn'] ?? null) ? $response['observations_bn'] : [],
            'recommendations_en' => is_array($response['recommendations_en'] ?? null) ? $response['recommendations_en'] : [],
            'recommendations_bn' => is_array($response['recommendations_bn'] ?? null) ? $response['recommendations_bn'] : [],
            'confidence_score' => (float) ($response['confidence_score'] ?? 0.80),
        ];
    }

    public function classifyNaturalLanguageIntent(string $sanitizedQuestion, array $allowedTools): array
    {
        $response = $this->postToGateway('/v1/classify-intent', [
            'question' => $sanitizedQuestion,
            'allowed_tools' => $allowedTools,
        ]);

        $tool = (string) ($response['tool'] ?? 'EXECUTIVE_SCOPE_SUMMARY');
        if (!in_array($tool, $allowedTools, true)) {
            $tool = 'EXECUTIVE_SCOPE_SUMMARY';
        }

        return [
            'tool' => $tool,
            'confidence' => (float) ($response['confidence'] ?? 0.78),
            'params' => is_array($response['params'] ?? null) ? $response['params'] : [],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    protected function postToGateway(string $path, array $payload): array
    {
        $baseUrl = rtrim((string) config('services.ai.gov_gateway_url'), '/');
        $token = (string) config('services.ai.gov_gateway_token');

        if ($baseUrl === '' || $token === '') {
            throw new AiProviderException(
                'Government-hosted AI gateway is not configured with authorized endpoint credentials.',
                'AI_GOV_GATEWAY_NOT_CONFIGURED',
                503,
                false
            );
        }

        $timeout = max(2, (int) config('services.ai.timeout_seconds', 8));
        $retries = max(0, (int) config('services.ai.max_retries', 2));
        $delayMs = max(50, (int) config('services.ai.retry_delay_ms', 200));

        try {
            $resp = Http::timeout($timeout)
                ->retry($retries, $delayMs, throw: false)
                ->withToken($token)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'X-IDMS-Residency' => 'BD_SOVEREIGN',
                ])
                ->post($baseUrl . $path, $payload);
        } catch (Throwable $e) {
            throw new AiProviderException(
                'Government-hosted AI gateway request failed: ' . $e->getMessage(),
                'AI_GATEWAY_TRANSPORT_ERROR',
                503,
                true
            );
        }

        if ($resp->status() === 429) {
            throw new AiProviderException(
                'Government-hosted AI gateway rate limit exceeded. Please retry shortly.',
                'AI_PROVIDER_RATE_LIMITED',
                429,
                true
            );
        }

        if (!$resp->successful()) {
            throw new AiProviderException(
                sprintf('Government-hosted AI gateway returned HTTP %d.', $resp->status()),
                'AI_GATEWAY_HTTP_ERROR',
                503,
                $resp->status() >= 500
            );
        }

        $json = $resp->json();
        return is_array($json) ? $json : [];
    }
}
