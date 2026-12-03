<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Enhance audit.audit_logs with Module 16 centralized audit trail columns,
     * correlation/organization/Keycloak references, change diffs, tamper-evident
     * SHA-256 hash chaining, and PostgreSQL append-only triggers.
     */
    public function up(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';
        $tableName = $isPgsql ? 'audit.audit_logs' : 'audit_logs';
        $orgsTable = $isPgsql ? 'core.organizations' : 'organizations';

        Schema::table($tableName, function (Blueprint $table) use ($orgsTable, $isPgsql) {
            $table->string('keycloak_sub', 150)->nullable()->index()->after('user_id');
            $table->uuid('organization_id')->nullable()->index()->after('administrative_unit_id');
            $table->string('module_code', 50)->nullable()->index()->after('action_name');
            $table->string('event_type', 50)->nullable()->index()->after('module_code');
            $table->string('severity', 20)->default('INFO')->index()->after('event_type');
            $table->string('correlation_id', 100)->nullable()->index()->after('user_agent');
            $table->json('changed_fields')->nullable()->after('new_values');
            $table->text('summary')->nullable()->after('changed_fields');
            $table->text('reason')->nullable()->after('summary');
            $table->json('metadata')->nullable()->after('reason');
            $table->unsignedBigInteger('sequence_no')->nullable()->index()->after('metadata');
            $table->char('previous_checksum_sha256', 64)->nullable()->after('sequence_no');
            $table->char('checksum_sha256', 64)->nullable()->index()->after('previous_checksum_sha256');

            if (Schema::hasTable($orgsTable)) {
                $table->foreign('organization_id')
                    ->references('id')
                    ->on($orgsTable)
                    ->onDelete('set null');
            }

            if (!$isPgsql) {
                $table->index(['module_code', 'created_at'], 'idx_audit_logs_module_created');
                $table->index(['event_type', 'severity', 'created_at'], 'idx_audit_logs_type_sev_created');
            }
        });

        if ($isPgsql) {
            DB::statement("CREATE INDEX IF NOT EXISTS idx_audit_logs_module_created ON {$tableName} (module_code, created_at DESC);");
            DB::statement("CREATE INDEX IF NOT EXISTS idx_audit_logs_type_sev_created ON {$tableName} (event_type, severity, created_at DESC);");
            DB::statement("CREATE INDEX IF NOT EXISTS idx_audit_logs_org_created ON {$tableName} (organization_id, created_at DESC);");

            // Enforce append-only storage at the PostgreSQL database engine level
            DB::statement(<<<'SQL'
                CREATE OR REPLACE FUNCTION audit.prevent_audit_log_mutation()
                RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'audit.audit_logs is append-only; UPDATE and DELETE operations are prohibited.'
                        USING ERRCODE = '42501';
                END;
                $$ LANGUAGE plpgsql;
            SQL);

            DB::statement('DROP TRIGGER IF EXISTS trg_prevent_audit_log_mutation ON audit.audit_logs;');
            DB::statement(<<<'SQL'
                CREATE TRIGGER trg_prevent_audit_log_mutation
                BEFORE UPDATE OR DELETE ON audit.audit_logs
                FOR EACH ROW
                EXECUTE FUNCTION audit.prevent_audit_log_mutation();
            SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';
        $tableName = $isPgsql ? 'audit.audit_logs' : 'audit_logs';

        if ($isPgsql) {
            DB::statement('DROP TRIGGER IF EXISTS trg_prevent_audit_log_mutation ON audit.audit_logs;');
            DB::statement('DROP FUNCTION IF EXISTS audit.prevent_audit_log_mutation();');
            DB::statement('DROP INDEX IF EXISTS audit.idx_audit_logs_module_created;');
            DB::statement('DROP INDEX IF EXISTS audit.idx_audit_logs_type_sev_created;');
            DB::statement('DROP INDEX IF EXISTS audit.idx_audit_logs_org_created;');
        }

        Schema::table($tableName, function (Blueprint $table) use ($isPgsql) {
            if (!$isPgsql) {
                $table->dropIndex('idx_audit_logs_module_created');
                $table->dropIndex('idx_audit_logs_type_sev_created');
            }
            $table->dropForeign(['organization_id']);
            $table->dropColumn([
                'keycloak_sub',
                'organization_id',
                'module_code',
                'event_type',
                'severity',
                'correlation_id',
                'changed_fields',
                'summary',
                'reason',
                'metadata',
                'sequence_no',
                'previous_checksum_sha256',
                'checksum_sha256',
            ]);
        });
    }
};
