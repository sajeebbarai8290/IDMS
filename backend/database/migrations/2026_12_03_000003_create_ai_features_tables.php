<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations for Module 17: Artificial Intelligence Features.
     * Supports PostgreSQL (`ai` schema) and SQLite (testing fallback).
     */
    public function up(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        if ($isPgsql) {
            DB::statement('CREATE SCHEMA IF NOT EXISTS ai;');
        }

        $usersTable = $isPgsql ? 'core.users' : 'users';
        $adminUnitsTable = $isPgsql ? 'core.administrative_units' : 'administrative_units';
        $organizationsTable = $isPgsql ? 'core.organizations' : 'organizations';

        $configsTable = $isPgsql ? 'ai.ai_configurations' : 'ai_configurations';
        $reportsTable = $isPgsql ? 'ai.ai_generated_reports' : 'ai_generated_reports';
        $queryLogsTable = $isPgsql ? 'ai.ai_query_logs' : 'ai_query_logs';
        $snapshotsTable = $isPgsql ? 'ai.ai_decision_snapshots' : 'ai_decision_snapshots';

        // 1. AI Governance & Provider Configuration
        Schema::create($configsTable, function (Blueprint $table) use ($usersTable) {
            $table->uuid('id')->primary();
            $table->string('config_key', 60)->unique();
            $table->boolean('is_enabled')->default(true)->index();
            $table->boolean('enable_report_generation')->default(true);
            $table->boolean('enable_predictive_analytics')->default(true);
            $table->boolean('enable_nl_search')->default(true);
            $table->string('active_provider', 40)->default('sovereign_local')
                ->comment('sovereign_local, gov_llm_gateway, external_approved');
            $table->string('active_model_name', 100)->default('idms-sovereign-advisory-v2');
            $table->string('active_model_version', 60)->default('2.0.0');
            $table->boolean('require_human_approval')->default(true);
            $table->unsignedInteger('max_query_length')->default(500);
            $table->unsignedInteger('rate_limit_per_minute')->default(30);
            $table->string('data_residency_policy', 60)->default('BD_SOVEREIGN_ONLY');
            $table->boolean('allow_external_provider')->default(false);
            $table->boolean('pii_masking_strict')->default(true);
            $table->boolean('prompt_injection_guard')->default(true);
            $table->uuid('updated_by')->nullable()->index();
            $table->timestamps();

            $table->foreign('updated_by')->references('id')->on($usersTable)->onDelete('set null');
        });

        // 2. AI-Assisted Draft Reports & Mandatory 4-Eye Human Approval Gate
        Schema::create($reportsTable, function (Blueprint $table) use (
            $usersTable,
            $adminUnitsTable,
            $organizationsTable
        ) {
            $table->uuid('id')->primary();
            $table->string('report_no', 60)->unique();
            $table->string('report_type', 50)->index()
                ->comment('DISASTER_SUMMARY, BENEFICIARY_STATISTICS, RELIEF_DISTRIBUTION, DAMAGE_ASSESSMENT, PROJECT_PROGRESS, EXECUTIVE_MANAGEMENT');
            $table->string('language', 15)->default('BILINGUAL')->comment('EN, BN, BILINGUAL');
            $table->string('title_en', 250);
            $table->string('title_bn', 300);
            $table->text('summary_en')->nullable();
            $table->text('summary_bn')->nullable();
            $table->json('sections_json')->nullable();
            $table->string('status', 40)->default('DRAFT_ADVISORY')->index()
                ->comment('QUEUED, PROCESSING, DRAFT_ADVISORY, UNDER_REVIEW, APPROVED_FOR_OFFICIAL_USE, REJECTED, FAILED');
            $table->text('advisory_disclaimer_en');
            $table->text('advisory_disclaimer_bn');
            $table->json('filters_json')->nullable();
            $table->date('reporting_period_from')->nullable();
            $table->date('reporting_period_to')->nullable();
            $table->json('data_sources_json')->nullable();
            $table->json('assumptions_json')->nullable();
            $table->json('limitations_json')->nullable();
            $table->json('actual_vs_estimate_json')->nullable();
            $table->decimal('confidence_score', 5, 4)->nullable();
            $table->text('uncertainty_note_en')->nullable();
            $table->text('uncertainty_note_bn')->nullable();
            $table->string('provider_name', 60);
            $table->string('model_name', 100);
            $table->string('model_version', 60);
            $table->boolean('is_async')->default(false)->index();
            $table->text('error_message')->nullable();
            $table->uuid('administrative_unit_id')->nullable()->index();
            $table->uuid('organization_id')->nullable()->index();
            $table->uuid('generated_by')->index();
            $table->timestamp('generated_at')->nullable()->index();
            $table->uuid('reviewed_by')->nullable()->index();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->uuid('approved_by')->nullable()->index();
            $table->timestamp('approved_at')->nullable();
            $table->text('approval_notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['report_type', 'status', 'created_at'], 'idx_ai_rpt_type_status');
            $table->foreign('administrative_unit_id')->references('id')->on($adminUnitsTable)->onDelete('restrict');
            $table->foreign('organization_id')->references('id')->on($organizationsTable)->onDelete('set null');
            $table->foreign('generated_by')->references('id')->on($usersTable)->onDelete('restrict');
            $table->foreign('reviewed_by')->references('id')->on($usersTable)->onDelete('set null');
            $table->foreign('approved_by')->references('id')->on($usersTable)->onDelete('set null');
        });

        // 3. Auditable Natural Language Search & Controlled Query Logs
        Schema::create($queryLogsTable, function (Blueprint $table) use (
            $usersTable,
            $adminUnitsTable,
            $organizationsTable
        ) {
            $table->uuid('id')->primary();
            $table->string('query_code', 60)->unique();
            $table->uuid('user_id')->index();
            $table->uuid('administrative_unit_id')->nullable()->index();
            $table->uuid('organization_id')->nullable()->index();
            $table->text('sanitized_question');
            $table->string('detected_language', 15)->default('EN');
            $table->string('intent_code', 60)->index();
            $table->string('execution_status', 30)->index()
                ->comment('COMPLETED, BLOCKED_POLICY, BLOCKED_INJECTION, PROVIDER_ERROR, DISABLED');
            $table->string('controlled_tool_name', 100)->nullable();
            $table->json('applied_scope_json')->nullable();
            $table->text('result_summary_en')->nullable();
            $table->text('result_summary_bn')->nullable();
            $table->json('result_payload_json')->nullable();
            $table->json('data_sources_json')->nullable();
            $table->json('limitations_json')->nullable();
            $table->decimal('confidence_score', 5, 4)->nullable();
            $table->string('provider_name', 60);
            $table->string('model_version', 60);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->unsignedInteger('pii_masked_count')->default(0);
            $table->json('security_flags_json')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['user_id', 'execution_status', 'created_at'], 'idx_ai_qlog_user_status');
            $table->foreign('user_id')->references('id')->on($usersTable)->onDelete('restrict');
            $table->foreign('administrative_unit_id')->references('id')->on($adminUnitsTable)->onDelete('set null');
            $table->foreign('organization_id')->references('id')->on($organizationsTable)->onDelete('set null');
        });

        // 4. Predictive Decision-Support Snapshots & Officer Acknowledgements
        Schema::create($snapshotsTable, function (Blueprint $table) use (
            $usersTable,
            $adminUnitsTable,
            $organizationsTable
        ) {
            $table->uuid('id')->primary();
            $table->string('snapshot_no', 60)->unique();
            $table->string('category', 50)->index();
            $table->string('severity', 20)->default('INFO')->index();
            $table->string('title_en', 250);
            $table->string('title_bn', 300);
            $table->string('advisory_status', 30)->default('DRAFT_ADVISORY');
            $table->string('review_status', 30)->default('PENDING_REVIEW')->index()
                ->comment('PENDING_REVIEW, ACKNOWLEDGED, ACTION_PLANNED, DISMISSED');
            $table->json('actual_basis_json')->nullable();
            $table->json('forecast_metrics_json')->nullable();
            $table->decimal('confidence_score', 5, 4)->nullable();
            $table->json('data_sources_json')->nullable();
            $table->json('assumptions_json')->nullable();
            $table->json('limitations_json')->nullable();
            $table->string('provider_name', 60);
            $table->string('model_version', 60);
            $table->uuid('administrative_unit_id')->nullable()->index();
            $table->uuid('organization_id')->nullable()->index();
            $table->uuid('generated_by')->nullable()->index();
            $table->uuid('reviewed_by')->nullable()->index();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['category', 'review_status', 'created_at'], 'idx_ai_snap_cat_rev');
            $table->foreign('administrative_unit_id')->references('id')->on($adminUnitsTable)->onDelete('set null');
            $table->foreign('organization_id')->references('id')->on($organizationsTable)->onDelete('set null');
            $table->foreign('generated_by')->references('id')->on($usersTable)->onDelete('set null');
            $table->foreign('reviewed_by')->references('id')->on($usersTable)->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        Schema::dropIfExists($isPgsql ? 'ai.ai_decision_snapshots' : 'ai_decision_snapshots');
        Schema::dropIfExists($isPgsql ? 'ai.ai_query_logs' : 'ai_query_logs');
        Schema::dropIfExists($isPgsql ? 'ai.ai_generated_reports' : 'ai_generated_reports');
        Schema::dropIfExists($isPgsql ? 'ai.ai_configurations' : 'ai_configurations');

        if ($isPgsql) {
            DB::statement('DROP SCHEMA IF EXISTS ai CASCADE;');
        }
    }
};
