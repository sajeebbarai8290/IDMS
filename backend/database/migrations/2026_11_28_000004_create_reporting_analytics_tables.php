<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations for Module 15: Reporting & Analytics.
     * Supports PostgreSQL (`analytics` schema) and SQLite (testing fallback).
     */
    public function up(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        if ($isPgsql) {
            DB::statement('CREATE SCHEMA IF NOT EXISTS analytics;');
        }

        $usersTable = $isPgsql ? 'core.users' : 'users';
        $adminUnitsTable = $isPgsql ? 'core.administrative_units' : 'administrative_units';
        $organizationsTable = $isPgsql ? 'core.organizations' : 'organizations';
        $disasterEventsTable = $isPgsql ? 'disaster.disaster_events' : 'disaster_events';

        $configsTable = $isPgsql ? 'analytics.report_configurations' : 'report_configurations';
        $exportsTable = $isPgsql ? 'analytics.report_exports' : 'report_exports';
        $sitrepsTable = $isPgsql ? 'analytics.situation_reports' : 'situation_reports';

        // 1. Saved Reusable Report Configurations (Report Builder)
        Schema::create($configsTable, function (Blueprint $table) use (
            $usersTable,
            $adminUnitsTable,
            $organizationsTable
        ) {
            $table->uuid('id')->primary();
            $table->string('config_code', 60)->unique();
            $table->string('title_en', 200);
            $table->string('title_bn', 250);
            $table->text('description_en')->nullable();
            $table->text('description_bn')->nullable();
            $table->string('report_type', 60)->index();
            $table->string('time_granularity', 30)->default('MONTHLY')->index();
            $table->json('selected_columns');
            $table->json('filters')->nullable();
            $table->string('group_by', 60)->nullable();
            $table->string('sort_by', 60)->nullable();
            $table->string('sort_dir', 10)->default('desc');
            $table->string('chart_type', 30)->default('BAR');
            $table->string('visibility', 30)->default('ORGANIZATION')->index()
                ->comment('PRIVATE, ORGANIZATION, JURISDICTION, NATIONAL');
            $table->uuid('administrative_unit_id')->nullable()->index();
            $table->uuid('organization_id')->nullable()->index();
            $table->uuid('owner_user_id')->nullable()->index();
            $table->boolean('is_system')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('last_run_at')->nullable();
            $table->uuid('created_by')->nullable()->index();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['report_type', 'visibility', 'is_active'], 'idx_rep_cfg_type_vis');
            $table->foreign('administrative_unit_id')->references('id')->on($adminUnitsTable)->onDelete('restrict');
            $table->foreign('organization_id')->references('id')->on($organizationsTable)->onDelete('set null');
            $table->foreign('owner_user_id')->references('id')->on($usersTable)->onDelete('set null');
            $table->foreign('created_by')->references('id')->on($usersTable)->onDelete('set null');
            $table->foreign('updated_by')->references('id')->on($usersTable)->onDelete('set null');
        });

        // 2. Queued & Completed Analytical Export Artifacts (PDF, XLSX, CSV, DOCX)
        Schema::create($exportsTable, function (Blueprint $table) use (
            $configsTable,
            $usersTable,
            $adminUnitsTable,
            $organizationsTable
        ) {
            $table->uuid('id')->primary();
            $table->string('export_no', 60)->unique();
            $table->uuid('report_configuration_id')->nullable()->index();
            $table->string('report_type', 60)->index();
            $table->string('format', 20)->index()->comment('PDF, XLSX, CSV, DOCX');
            $table->string('title_en', 200);
            $table->string('title_bn', 250);
            $table->json('filters')->nullable();
            $table->json('selected_columns')->nullable();
            $table->string('status', 30)->default('PENDING')->index()
                ->comment('PENDING, PROCESSING, COMPLETED, FAILED');
            $table->boolean('is_async')->default(false)->index();
            $table->unsignedInteger('total_rows')->default(0);
            $table->string('storage_disk', 40)->default('reports_private');
            $table->string('file_path', 500)->nullable();
            $table->string('file_name', 255)->nullable();
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('file_size_bytes')->nullable();
            $table->char('sha256_hash', 64)->nullable();
            $table->json('data_sources')->nullable();
            $table->json('completeness_warnings')->nullable();
            $table->text('methodology_notes')->nullable();
            $table->text('error_message')->nullable();
            $table->uuid('administrative_unit_id')->nullable()->index();
            $table->uuid('organization_id')->nullable()->index();
            $table->uuid('requested_by')->index();
            $table->timestamp('generated_at')->nullable()->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['requested_by', 'status', 'created_at'], 'idx_rep_exp_req_status');
            $table->foreign('report_configuration_id')->references('id')->on($configsTable)->onDelete('set null');
            $table->foreign('administrative_unit_id')->references('id')->on($adminUnitsTable)->onDelete('restrict');
            $table->foreign('organization_id')->references('id')->on($organizationsTable)->onDelete('set null');
            $table->foreign('requested_by')->references('id')->on($usersTable)->onDelete('restrict');
        });

        // 3. Automated & Historical Situation Reports (SitReps)
        Schema::create($sitrepsTable, function (Blueprint $table) use (
            $disasterEventsTable,
            $adminUnitsTable,
            $organizationsTable,
            $usersTable
        ) {
            $table->uuid('id')->primary();
            $table->string('sitrep_no', 60)->unique();
            $table->string('period_type', 30)->default('DAILY')->index()
                ->comment('DAILY, WEEKLY, EVENT, AD_HOC');
            $table->date('report_date')->index();
            $table->uuid('disaster_event_id')->nullable()->index();
            $table->uuid('administrative_unit_id')->nullable()->index();
            $table->uuid('organization_id')->nullable()->index();
            $table->string('title_en', 220);
            $table->string('title_bn', 260);
            $table->text('executive_summary_en')->nullable();
            $table->text('executive_summary_bn')->nullable();
            $table->json('metrics_snapshot');
            $table->json('data_sources');
            $table->json('completeness_notices')->nullable();
            $table->text('methodology_notes')->nullable();
            $table->json('filters')->nullable();
            $table->string('status', 30)->default('GENERATED')->index()
                ->comment('GENERATED, PUBLISHED, ARCHIVED');
            $table->uuid('generated_by')->nullable()->index();
            $table->timestamp('generated_at')->index();
            $table->uuid('published_by')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['report_date', 'period_type', 'status'], 'idx_rep_sitrep_date');
            $table->foreign('disaster_event_id')->references('id')->on($disasterEventsTable)->onDelete('set null');
            $table->foreign('administrative_unit_id')->references('id')->on($adminUnitsTable)->onDelete('restrict');
            $table->foreign('organization_id')->references('id')->on($organizationsTable)->onDelete('set null');
            $table->foreign('generated_by')->references('id')->on($usersTable)->onDelete('set null');
            $table->foreign('published_by')->references('id')->on($usersTable)->onDelete('set null');
            $table->foreign('created_by')->references('id')->on($usersTable)->onDelete('set null');
            $table->foreign('updated_by')->references('id')->on($usersTable)->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        $configsTable = $isPgsql ? 'analytics.report_configurations' : 'report_configurations';
        $exportsTable = $isPgsql ? 'analytics.report_exports' : 'report_exports';
        $sitrepsTable = $isPgsql ? 'analytics.situation_reports' : 'situation_reports';

        Schema::dropIfExists($sitrepsTable);
        Schema::dropIfExists($exportsTable);
        Schema::dropIfExists($configsTable);

        if ($isPgsql) {
            DB::statement('DROP SCHEMA IF EXISTS analytics CASCADE;');
        }
    }
};
