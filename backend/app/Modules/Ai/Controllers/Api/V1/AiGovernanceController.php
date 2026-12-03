<?php

namespace App\Modules\Ai\Controllers\Api\V1;

use App\Core\Models\AuditLog;
use App\Http\Controllers\Controller;
use App\Modules\Ai\Exceptions\AiProviderException;
use App\Modules\Ai\Models\AiConfiguration;
use App\Modules\Ai\Models\AiGeneratedReport;
use App\Modules\Ai\Requests\UpdateAiConfigRequest;
use App\Modules\Ai\Resources\AiConfigurationResource;
use App\Modules\Ai\Services\AiProviderManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AiGovernanceController extends Controller
{
    public function __construct(
        protected AiProviderManager $providerManager
    ) {}

    public function status(): JsonResponse
    {
        Gate::authorize('viewInsights', AiGeneratedReport::class);

        $config = $this->providerManager->getConfiguration();
        try {
            $providerHealth = $this->providerManager->resolveProvider($config)->healthCheck();
        } catch (AiProviderException $e) {
            $providerHealth = [
                'provider' => $config->active_provider,
                'model_name' => $config->active_model_name,
                'model_version' => $config->active_model_version,
                'status' => 'POLICY_BLOCKED',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
            ];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'is_enabled' => (bool) ($config->is_enabled && config('services.ai.enabled', true)),
                'enable_report_generation' => (bool) $config->enable_report_generation,
                'enable_predictive_analytics' => (bool) $config->enable_predictive_analytics,
                'enable_nl_search' => (bool) $config->enable_nl_search,
                'require_human_approval' => true,
                'data_residency_policy' => $config->data_residency_policy,
                'pii_masking_strict' => (bool) $config->pii_masking_strict,
                'prompt_injection_guard' => (bool) $config->prompt_injection_guard,
                'provider' => $providerHealth,
            ],
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function showConfig(): JsonResponse
    {
        Gate::authorize('configureModel', AiConfiguration::class);

        return response()->json([
            'success' => true,
            'data' => new AiConfigurationResource(AiConfiguration::current()),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function updateConfig(UpdateAiConfigRequest $request): JsonResponse
    {
        Gate::authorize('configureModel', AiConfiguration::class);

        $config = AiConfiguration::current();
        $oldValues = $config->only([
            'is_enabled',
            'enable_report_generation',
            'enable_predictive_analytics',
            'enable_nl_search',
            'active_provider',
            'data_residency_policy',
            'allow_external_provider',
            'rate_limit_per_minute',
        ]);

        $payload = $request->validated();
        // Enforce mandatory human approval invariant regardless of request input
        $payload['require_human_approval'] = true;
        $payload['updated_by'] = $request->user()->id;

        $config->update($payload);

        AuditLog::log(
            'AI_CONFIGURATION_UPDATED',
            'ai.ai_configurations',
            $config->id,
            $oldValues,
            $config->only(array_keys($oldValues)),
            $request->user(),
            $request->user()->administrative_unit_id,
            ['module_code' => 'ai', 'event_type' => 'CONFIGURATION', 'severity' => 'HIGH']
        );

        return response()->json([
            'success' => true,
            'data' => new AiConfigurationResource($config->fresh()),
            'message' => 'AI governance configuration updated successfully.',
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
