<?php

namespace App\Modules\Ai\Services;

use App\Core\Models\User;
use App\Modules\Ai\Adapters\ApprovedExternalAiAdapter;
use App\Modules\Ai\Adapters\GovernmentHostedLlmAdapter;
use App\Modules\Ai\Adapters\SovereignDeterministicAiAdapter;
use App\Modules\Ai\Contracts\AiProviderInterface;
use App\Modules\Ai\Exceptions\AiProviderException;
use App\Modules\Ai\Models\AiConfiguration;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Resolves the active AI provider adapter, enforces administrator kill-switches,
 * data residency policies, and per-user rate limits.
 */
class AiProviderManager
{
    public function __construct(
        protected SovereignDeterministicAiAdapter $sovereignAdapter,
        protected GovernmentHostedLlmAdapter $govLlmAdapter,
        protected ApprovedExternalAiAdapter $externalAdapter
    ) {}

    public function getConfiguration(): AiConfiguration
    {
        return AiConfiguration::current();
    }

    public function assertFeatureEnabled(string $featureFlag): AiConfiguration
    {
        $config = $this->getConfiguration();

        if (!$config->is_enabled || !config('services.ai.enabled', true)) {
            throw new AiProviderException(
                'AI features are currently disabled by system administrators.',
                'AI_FEATURES_DISABLED',
                503,
                false
            );
        }

        if ($featureFlag !== '' && isset($config->{$featureFlag}) && !$config->{$featureFlag}) {
            throw new AiProviderException(
                sprintf('AI capability (%s) is currently disabled by administrator policy.', $featureFlag),
                'AI_CAPABILITY_DISABLED',
                503,
                false
            );
        }

        return $config;
    }

    public function enforceUserRateLimit(User $actor, AiConfiguration $config): void
    {
        $maxPerMinute = max(1, (int) $config->rate_limit_per_minute);
        $key = 'idms-ai-rate:' . $actor->id;

        if (RateLimiter::tooManyAttempts($key, $maxPerMinute)) {
            $retryAfter = RateLimiter::availableIn($key);
            throw new AiProviderException(
                sprintf('AI request rate limit exceeded. Please retry after %d second(s).', $retryAfter),
                'AI_RATE_LIMIT_EXCEEDED',
                429,
                true
            );
        }

        RateLimiter::hit($key, 60);
    }

    public function resolveProvider(?AiConfiguration $config = null): AiProviderInterface
    {
        $config ??= $this->getConfiguration();
        $driver = $config->active_provider ?: (string) config('services.ai.provider', 'sovereign_local');

        return match ($driver) {
            'gov_llm_gateway' => $this->govLlmAdapter,
            'external_approved' => $this->resolveExternalSafely($config),
            default => $this->sovereignAdapter,
        };
    }

    protected function resolveExternalSafely(AiConfiguration $config): AiProviderInterface
    {
        if (!$config->allow_external_provider || $config->data_residency_policy === 'BD_SOVEREIGN_ONLY') {
            throw new AiProviderException(
                'External AI providers are prohibited under current BD_SOVEREIGN_ONLY data residency policy.',
                'AI_RESIDENCY_BLOCKED',
                403,
                false
            );
        }

        return $this->externalAdapter;
    }
}
