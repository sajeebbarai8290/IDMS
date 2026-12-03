<?php

namespace App\Modules\Ai\Adapters;

use App\Modules\Ai\Contracts\AiProviderInterface;
use App\Modules\Ai\Exceptions\AiProviderException;
use App\Modules\Ai\Models\AiConfiguration;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Fail-closed adapter for explicitly authorized external AI providers.
 * Requires explicit configuration authorization, zero-training headers, and strictly PII-stripped inputs.
 */
class ApprovedExternalAiAdapter implements AiProviderInterface
{
    public function getProviderName(): string
    {
        return 'external_approved';
    }

    public function getModelName(): string
    {
        return (string) config('services.ai.model_name', 'approved-external-model');
    }

    public function getModelVersion(): string
    {
        return (string) config('services.ai.model_version', '1.0.0');
    }

    public function isExternal(): bool
    {
        return true;
    }

    public function healthCheck(): array
    {
        $authorized = $this->isAuthorized();

        return [
            'provider' => $this->getProviderName(),
            'model_name' => $this->getModelName(),
            'model_version' => $this->getModelVersion(),
            'is_external' => true,
            'status' => $authorized ? 'AUTHORIZED_READY' : 'LOCKED_UNAUTHORIZED',
            'residency' => 'EXTERNAL_ZERO_TRAINING_STRICT',
        ];
    }

    public function synthesizeNarrative(array $sanitizedContext, string $reportType, string $language): array
    {
        $response = $this->postOutbound('/v1/advisory/synthesize', [
            'report_type' => $reportType,
            'language' => $language,
            'aggregated_metrics_only' => $sanitizedContext,
        ]);

        return [
            'summary_en' => (string) ($response['summary_en'] ?? 'External advisory summary unavailable.'),
            'summary_bn' => (string) ($response['summary_bn'] ?? 'বাহ্যিক এআই সারসংক্ষেপ পাওয়া যায়নি।'),
            'observations_en' => is_array($response['observations_en'] ?? null) ? $response['observations_en'] : [],
            'observations_bn' => is_array($response['observations_bn'] ?? null) ? $response['observations_bn'] : [],
            'recommendations_en' => is_array($response['recommendations_en'] ?? null) ? $response['recommendations_en'] : [],
            'recommendations_bn' => is_array($response['recommendations_bn'] ?? null) ? $response['recommendations_bn'] : [],
            'confidence_score' => (float) ($response['confidence_score'] ?? 0.78),
        ];
    }

    public function classifyNaturalLanguageIntent(string $sanitizedQuestion, array $allowedTools): array
    {
        $response = $this->postOutbound('/v1/advisory/intent', [
            'sanitized_question' => $sanitizedQuestion,
            'allowed_tools' => $allowedTools,
        ]);

        $tool = (string) ($response['tool'] ?? 'EXECUTIVE_SCOPE_SUMMARY');
        if (!in_array($tool, $allowedTools, true)) {
            $tool = 'EXECUTIVE_SCOPE_SUMMARY';
        }

        return [
            'tool' => $tool,
            'confidence' => (float) ($response['confidence'] ?? 0.75),
            'params' => is_array($response['params'] ?? null) ? $response['params'] : [],
        ];
    }

    protected function isAuthorized(): bool
    {
        $config = AiConfiguration::current();

        return $config->allow_external_provider
            && $config->data_residency_policy !== 'BD_SOVEREIGN_ONLY'
            && (bool) config('services.ai.external_authorized', false)
            && !empty(config('services.ai.external_endpoint'))
            && !empty(config('services.ai.external_api_key'));
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    protected function postOutbound(string $path, array $payload): array
    {
        if (!$this->isAuthorized()) {
            throw new AiProviderException(
                'External AI provider access is blocked by sovereign data residency policy or missing authorization.',
                'AI_EXTERNAL_UNAUTHORIZED',
                403,
                false
            );
        }

        $endpoint = rtrim((string) config('services.ai.external_endpoint'), '/');
        $apiKey = (string) config('services.ai.external_api_key');

        try {
            $resp = Http::timeout(max(2, (int) config('services.ai.timeout_seconds', 8)))
                ->retry(max(0, (int) config('services.ai.max_retries', 2)), max(50, (int) config('services.ai.retry_delay_ms', 200)), throw: false)
                ->withToken($apiKey)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'X-No-Train' => 'true',
                    'X-Data-Retention' => 'zero',
                ])
                ->post($endpoint . $path, $payload);
        } catch (Throwable $e) {
            throw new AiProviderException(
                'External AI provider connection failed: ' . $e->getMessage(),
                'AI_EXTERNAL_TRANSPORT_ERROR',
                503,
                true
            );
        }

        if ($resp->status() === 429) {
            throw new AiProviderException(
                'External AI provider rate limit exceeded.',
                'AI_PROVIDER_RATE_LIMITED',
                429,
                true
            );
        }

        if (!$resp->successful()) {
            throw new AiProviderException(
                sprintf('External AI provider returned HTTP %d.', $resp->status()),
                'AI_EXTERNAL_HTTP_ERROR',
                503,
                $resp->status() >= 500
            );
        }

        $json = $resp->json();
        return is_array($json) ? $json : [];
    }
}
