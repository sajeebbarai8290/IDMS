<?php

namespace Tests\Unit\Ai;

use App\Modules\Ai\Adapters\ApprovedExternalAiAdapter;
use App\Modules\Ai\Adapters\GovernmentHostedLlmAdapter;
use App\Modules\Ai\Exceptions\AiProviderException;
use App\Modules\Ai\Models\AiConfiguration;
use Database\Seeders\AdministrativeUnitSeeder;
use Database\Seeders\UserManagementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiProviderFailureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdministrativeUnitSeeder::class);
        $this->seed(UserManagementSeeder::class);
    }

    public function test_gov_llm_gateway_fails_closed_when_unconfigured(): void
    {
        config()->set('services.ai.gov_gateway_url', null);
        config()->set('services.ai.gov_gateway_token', null);

        $adapter = new GovernmentHostedLlmAdapter();

        $this->expectException(AiProviderException::class);
        $adapter->classifyNaturalLanguageIntent('Show active floods', ['ACTIVE_DISASTERS_BY_TYPE']);
    }

    public function test_gov_llm_gateway_maps_rate_limit_429_and_server_500_cleanly(): void
    {
        config()->set('services.ai.gov_gateway_url', 'https://llm.bcc.gov.bd.local');
        config()->set('services.ai.gov_gateway_token', 'test-token-not-real');
        config()->set('services.ai.max_retries', 0);

        Http::fake([
            'https://llm.bcc.gov.bd.local/*' => Http::sequence()
                ->push(['error' => 'Too Many Requests'], 429)
                ->push(['error' => 'Internal error'], 503),
        ]);

        $adapter = new GovernmentHostedLlmAdapter();

        try {
            $adapter->synthesizeNarrative(['kpis' => []], 'EXECUTIVE_MANAGEMENT', 'EN');
            $this->fail('Expected AiProviderException on 429 rate limit.');
        } catch (AiProviderException $e) {
            $this->assertSame(429, $e->httpStatus);
            $this->assertSame('AI_PROVIDER_RATE_LIMITED', $e->errorCode);
        }

        try {
            $adapter->classifyNaturalLanguageIntent('Show low stock', ['WAREHOUSE_LOW_STOCK']);
            $this->fail('Expected AiProviderException on 503 gateway outage.');
        } catch (AiProviderException $e) {
            $this->assertSame(503, $e->httpStatus);
            $this->assertSame('AI_GATEWAY_HTTP_ERROR', $e->errorCode);
        }
    }

    public function test_external_provider_blocks_outbound_calls_under_sovereign_residency_policy(): void
    {
        $config = AiConfiguration::current();
        $config->update([
            'allow_external_provider' => false,
            'data_residency_policy' => 'BD_SOVEREIGN_ONLY',
        ]);

        $adapter = new ApprovedExternalAiAdapter();

        try {
            $adapter->synthesizeNarrative(['kpis' => []], 'DISASTER_SUMMARY', 'EN');
            $this->fail('Expected AiProviderException when external provider is unauthorized.');
        } catch (AiProviderException $e) {
            $this->assertSame(403, $e->httpStatus);
            $this->assertSame('AI_EXTERNAL_UNAUTHORIZED', $e->errorCode);
        }
    }
}
