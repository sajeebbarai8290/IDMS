<?php

namespace Tests\Feature\Api\V1;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\AuditLog;
use App\Core\Models\User;
use App\Core\Services\AuditService;
use App\Modules\Beneficiary\Models\Household;
use App\Modules\Document\Models\Document;
use App\Modules\Document\Models\DocumentCategory;
use App\Modules\UserManagement\Models\Organization;
use App\Modules\UserManagement\Models\Permission;
use App\Modules\UserManagement\Models\Role;
use Database\Seeders\AdministrativeUnitSeeder;
use Database\Seeders\UserManagementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditModuleTest extends TestCase
{
    use RefreshDatabase;

    protected string $privateKey;
    protected string $cleanX5cCert;
    protected string $kid = 'idms-audit-test-key-2026';
    protected string $issuer = 'http://localhost:8080/realms/idms-gov-realm';
    protected string $audience = 'idms-backend-api';

    protected AdministrativeUnit $nationalUnit;
    protected AdministrativeUnit $khulnaDistrict;
    protected AdministrativeUnit $dacopeUpazila;
    protected AdministrativeUnit $barishalDistrict;

    protected Organization $modmrOrg;
    protected Organization $khulnaOrg;
    protected Organization $barishalOrg;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents_private');

        $this->seed(AdministrativeUnitSeeder::class);
        $this->seed(UserManagementSeeder::class);

        $this->nationalUnit = AdministrativeUnit::where('tier_level', 'NATIONAL')->firstOrFail();
        $this->khulnaDistrict = AdministrativeUnit::where('code', '47')->firstOrFail();
        $this->dacopeUpazila = AdministrativeUnit::where('code', '12')->firstOrFail();
        $this->barishalDistrict = AdministrativeUnit::where('code', '10')->firstOrFail();

        $this->modmrOrg = Organization::where('org_code', 'MODMR-HQ')->firstOrFail();
        $this->khulnaOrg = Organization::where('org_code', 'DIST-KHL')->firstOrFail();
        $this->barishalOrg = Organization::create([
            'org_code' => 'DIST-BAR-AUD',
            'name_en' => 'Barishal District DDMC',
            'name_bn' => 'বরিশাল জেলা ডিডিএমসি',
            'org_type' => 'DISTRICT_ADMIN',
            'tier_level' => 'DISTRICT',
            'administrative_unit_id' => $this->barishalDistrict->id,
            'is_active' => true,
        ]);

        $this->seedKeycloakKeypair();
    }

    protected function seedKeycloakKeypair(): void
    {
        $configPath = null;
        if (PHP_OS_FAMILY === 'Windows') {
            $candidates = [
                'C:/wamp64/bin/apache/apache2.4.65/conf/openssl.cnf',
                'C:/wamp64/bin/php/php8.3.14/extras/ssl/openssl.cnf',
                'C:/wamp64/bin/php/php8.2.26/extras/ssl/openssl.cnf',
            ];
            foreach ($candidates as $path) {
                if (file_exists($path)) {
                    $configPath = $path;
                    break;
                }
            }
        }

        $keyConfig = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        if ($configPath) {
            $keyConfig['config'] = $configPath;
        }

        $res = openssl_pkey_new($keyConfig);
        openssl_pkey_export($res, $privateKeyPem, null, $configPath ? ['config' => $configPath] : []);
        $this->privateKey = $privateKeyPem;

        $dn = ['commonName' => 'audit-test.idms.modmr.gov.bd'];
        $csr = openssl_csr_new($dn, $res, $configPath ? ['config' => $configPath] : []);
        $cert = openssl_csr_sign($csr, null, $res, 365, $configPath ? ['config' => $configPath] : []);
        openssl_x509_export($cert, $x509Pem);

        $this->cleanX5cCert = trim(str_replace(
            ['-----BEGIN CERTIFICATE-----', '-----END CERTIFICATE-----', "\r", "\n"],
            '',
            $x509Pem
        ));

        config([
            'services.keycloak.base_url' => 'http://localhost:8080',
            'services.keycloak.realm' => 'idms-gov-realm',
            'services.keycloak.issuer' => $this->issuer,
            'services.keycloak.audience' => $this->audience,
        ]);

        Cache::put('keycloak:jwks:idms-gov-realm', [
            [
                'kid' => $this->kid,
                'kty' => 'RSA',
                'alg' => 'RS256',
                'use' => 'sig',
                'x5c' => [$this->cleanX5cCert],
            ],
        ], 3600);
    }

    protected function makeJwt(array $claims): string
    {
        $header = ['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $this->kid];
        $encode = fn (array $d) => rtrim(strtr(base64_encode(json_encode($d)), '+/', '-_'), '=');
        $segments = [$encode($header), $encode($claims)];
        openssl_sign(implode('.', $segments), $signature, $this->privateKey, OPENSSL_ALGO_SHA256);
        $segments[] = rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
        return implode('.', $segments);
    }

    protected function createActorWithToken(
        string $roleCode,
        AdministrativeUnit $unit,
        Organization $org,
        string $email
    ): array {
        $sub = (string) Str::uuid();
        $user = User::create([
            'keycloak_sub' => $sub,
            'email' => $email,
            'full_name_en' => "{$roleCode} Officer",
            'full_name_bn' => 'নিরীক্ষা কর্মকর্তা',
            'role_code' => $roleCode,
            'administrative_unit_id' => $unit->id,
            'organization_id' => $org->id,
            'is_active' => true,
            'account_status' => User::STATUS_ACTIVE,
        ]);

        $token = $this->makeJwt([
            'iss' => $this->issuer,
            'aud' => $this->audience,
            'sub' => $sub,
            'preferred_username' => strtolower($roleCode),
            'email' => $email,
            'name' => $user->full_name_en,
            'roles' => [$roleCode],
            'exp' => time() + 3600,
            'nbf' => time() - 5,
            'iat' => time() - 5,
            'administrative_profile' => [
                'tier_level' => $unit->tier_level,
                'scope_id' => $unit->id,
                'ancestry_path' => $unit->ancestry_path,
            ],
        ]);

        return [$user, $token];
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/audit/dashboard')->assertStatus(401);
        $this->getJson('/api/v1/audit/logs')->assertStatus(401);
        $this->getJson('/api/v1/audit/logs/pii-access')->assertStatus(401);
        $this->getJson('/api/v1/audit/reports/security-events')->assertStatus(401);
    }

    public function test_rbac_permissions_and_immutability_are_enforced(): void
    {
        [$auditor, $auditorToken] = $this->createActorWithToken(
            'ROLE_NATIONAL_AUDITOR',
            $this->nationalUnit,
            $this->modmrOrg,
            'auditor@modmr.gov.bd'
        );
        [$superAdmin, $superAdminToken] = $this->createActorWithToken(
            'ROLE_SUPER_ADMIN',
            $this->nationalUnit,
            $this->modmrOrg,
            'superadmin@modmr.gov.bd'
        );
        [$uno, $unoToken] = $this->createActorWithToken(
            'ROLE_UNO',
            $this->dacopeUpazila,
            $this->khulnaOrg,
            'uno.dacope@modmr.gov.bd'
        );
        [, $partnerToken] = $this->createActorWithToken(
            'ROLE_EXTERNAL_PARTNER',
            $this->nationalUnit,
            $this->modmrOrg,
            'partner@wfp.org'
        );
        [, $enumToken] = $this->createActorWithToken(
            'ROLE_FIELD_ENUMERATOR',
            $this->dacopeUpazila,
            $this->khulnaOrg,
            'enum@modmr.gov.bd'
        );

        $sampleLog = app(AuditService::class)->record(
            'RELIEF_ALLOCATION_SANCTIONED',
            'App\\Modules\\Relief\\Models\\ReliefAllocation',
            (string) Str::uuid(),
            ['status' => 'DRAFT'],
            ['status' => 'SANCTIONED'],
            $uno,
            $this->dacopeUpazila->id
        );

        // Unauthorized roles blocked
        $this->withToken($partnerToken)->getJson('/api/v1/audit/logs')->assertStatus(403);
        $this->withToken($enumToken)->getJson('/api/v1/audit/logs')->assertStatus(403);

        // UNO can view logs in scope, but cannot export or verify global chain
        $this->withToken($unoToken)->getJson('/api/v1/audit/logs')->assertStatus(200);
        $this->withToken($unoToken)->postJson('/api/v1/audit/export', ['format' => 'CSV'])->assertStatus(403);
        $this->withToken($unoToken)->postJson('/api/v1/audit/integrity/verify')->assertStatus(403);

        // Super Admin and Auditor cannot edit or delete audit logs via API
        $this->withToken($superAdminToken)->putJson("/api/v1/audit/logs/{$sampleLog->id}", ['action_name' => 'HACKED'])->assertStatus(403);
        $this->withToken($superAdminToken)->deleteJson("/api/v1/audit/logs/{$sampleLog->id}")->assertStatus(403);
        $this->withToken($auditorToken)->deleteJson("/api/v1/audit/logs/{$sampleLog->id}")->assertStatus(403);
        $this->assertDatabaseHas('audit_logs', ['id' => $sampleLog->id, 'action_name' => 'RELIEF_ALLOCATION_SANCTIONED']);
    }

    public function test_hierarchical_jurisdiction_isolation_and_pii_audit_gating(): void
    {
        [$khulnaDrro, $khulnaDrroToken] = $this->createActorWithToken(
            'ROLE_DRRO',
            $this->khulnaDistrict,
            $this->khulnaOrg,
            'drro.khulna@modmr.gov.bd'
        );
        [$barishalDrro] = $this->createActorWithToken(
            'ROLE_DRRO',
            $this->barishalDistrict,
            $this->barishalOrg,
            'drro.barishal@modmr.gov.bd'
        );
        [, $auditorToken] = $this->createActorWithToken(
            'ROLE_NATIONAL_AUDITOR',
            $this->nationalUnit,
            $this->modmrOrg,
            'auditor2@modmr.gov.bd'
        );

        /** @var AuditService $audit */
        $audit = app(AuditService::class);

        $khulnaLog = $audit->record(
            'DAMAGE_ASSESSMENT_VERIFIED',
            'App\\Modules\\DamageAssessment\\Models\\DamageAssessment',
            (string) Str::uuid(),
            ['status' => 'SUBMITTED'],
            ['status' => 'VERIFIED'],
            $khulnaDrro,
            $this->dacopeUpazila->id,
            ['organization_id' => $this->khulnaOrg->id]
        );

        $barishalLog = $audit->record(
            'DAMAGE_ASSESSMENT_VERIFIED',
            'App\\Modules\\DamageAssessment\\Models\\DamageAssessment',
            (string) Str::uuid(),
            ['status' => 'SUBMITTED'],
            ['status' => 'VERIFIED'],
            $barishalDrro,
            $this->barishalDistrict->id,
            ['organization_id' => $this->barishalOrg->id]
        );

        $piiLog = $audit->record(
            'PII_DECRYPTION_ACCESSED',
            Household::class,
            (string) Str::uuid(),
            null,
            ['household_code' => 'HH-KHL-001', 'hoh_nid' => '1985123456789'],
            $khulnaDrro,
            $this->dacopeUpazila->id,
            ['organization_id' => $this->khulnaOrg->id]
        );

        // Khulna DRRO sees Khulna/Dacope logs, NOT Barishal logs
        $listRes = $this->withToken($khulnaDrroToken)->getJson('/api/v1/audit/logs')->assertStatus(200);
        $ids = collect($listRes->json('data'))->pluck('id')->all();
        $this->assertContains($khulnaLog->id, $ids);
        $this->assertNotContains($barishalLog->id, $ids);

        // Direct detail access to Barishal log is denied (403)
        $this->withToken($khulnaDrroToken)->getJson("/api/v1/audit/logs/{$barishalLog->id}")->assertStatus(403);

        // National Auditor sees both
        $natRes = $this->withToken($auditorToken)->getJson('/api/v1/audit/logs')->assertStatus(200);
        $natIds = collect($natRes->json('data'))->pluck('id')->all();
        $this->assertContains($khulnaLog->id, $natIds);
        $this->assertContains($barishalLog->id, $natIds);

        // PII masking & dedicated PII ledger
        $piiRes = $this->withToken($khulnaDrroToken)->getJson('/api/v1/audit/logs/pii-access')->assertStatus(200);
        $piiRecord = collect($piiRes->json('data'))->firstWhere('id', $piiLog->id);
        $this->assertNotNull($piiRecord);
        $this->assertSame('*********6789', $piiRecord['new_values']['hoh_nid']);

        // Remove audit.pii_access.view from a custom role and verify PII logs are hidden
        $customRole = Role::create([
            'code' => 'ROLE_LIMITED_AUDITOR',
            'name_en' => 'Limited Auditor',
            'name_bn' => 'সীমিত নিরীক্ষক',
            'tier_level' => 'NATIONAL',
            'hierarchy_rank' => 1,
            'is_system' => false,
            'is_active' => true,
        ]);
        $viewPerm = Permission::where('code', 'audit.log.view')->firstOrFail();
        $customRole->permissions()->attach($viewPerm->id, ['created_at' => now()]);
        [, $limitedToken] = $this->createActorWithToken(
            'ROLE_LIMITED_AUDITOR',
            $this->nationalUnit,
            $this->modmrOrg,
            'limited@modmr.gov.bd'
        );

        $this->withToken($limitedToken)->getJson('/api/v1/audit/logs/pii-access')->assertStatus(403);
        $this->withToken($limitedToken)->getJson("/api/v1/audit/logs/{$piiLog->id}")->assertStatus(403);
    }

    public function test_login_logout_sensitive_document_access_correlation_id_and_self_auditing(): void
    {
        [$drro, $drroToken] = $this->createActorWithToken(
            'ROLE_DRRO',
            $this->khulnaDistrict,
            $this->khulnaOrg,
            'drro.events@modmr.gov.bd'
        );

        $cid = 'corr-idms-audit-test-001';

        // 1. Login sync & logout with Correlation ID propagation
        $syncRes = $this->withToken($drroToken)
            ->withHeader('X-Correlation-ID', $cid)
            ->postJson('/api/v1/auth/sync')
            ->assertStatus(200);
        $syncRes->assertHeader('X-Correlation-ID', $cid);

        $this->assertDatabaseHas('audit_logs', [
            'action_name' => 'USER_LOGIN',
            'user_id' => $drro->id,
            'correlation_id' => $cid,
            'module_code' => 'auth',
            'event_type' => AuditService::EVENT_AUTH,
        ]);

        $this->withToken($drroToken)
            ->withHeader('X-Correlation-ID', $cid)
            ->postJson('/api/v1/auth/logout')
            ->assertStatus(200);

        $this->assertDatabaseHas('audit_logs', [
            'action_name' => 'USER_LOGOUT',
            'user_id' => $drro->id,
            'correlation_id' => $cid,
        ]);

        // 2. Confidential document upload + download logs DOCUMENT_SENSITIVE_DOWNLOADED without duplicating upload log
        $category = DocumentCategory::create([
            'code' => 'CONFIDENTIAL_MEMO',
            'name_en' => 'Confidential Memo',
            'name_bn' => 'গোপনীয় স্মারক',
            'is_active' => true,
            'is_system' => false,
        ]);

        $uploadRes = $this->withToken($drroToken)->post('/api/v1/documents', [
            'category_id' => $category->id,
            'document_type' => 'GOVERNMENT_ORDER',
            'title_bn' => 'গোপনীয় আদেশ',
            'title_en' => 'Confidential Order',
            'classification' => 'CONFIDENTIAL',
            'administrative_unit_id' => $this->khulnaDistrict->id,
            'file' => UploadedFile::fake()->createWithContent('secret-order.pdf', "%PDF-1.4\nConfidential Order\n%%EOF"),
        ])->assertStatus(201);

        $docId = $uploadRes->json('data.id');
        $this->assertSame(1, AuditLog::where('auditable_id', $docId)->where('action_name', 'DOCUMENT_UPLOADED')->count());

        $this->withToken($drroToken)->get("/api/v1/documents/{$docId}/download")->assertStatus(200);

        $this->assertDatabaseHas('audit_logs', [
            'action_name' => 'DOCUMENT_SENSITIVE_DOWNLOADED',
            'auditable_id' => $docId,
            'event_type' => AuditService::EVENT_DOCUMENT_ACCESS,
            'severity' => AuditService::SEVERITY_HIGH,
        ]);

        // 3. Viewing detail of an audit log records AUDIT_LOG_VIEWED
        $downloadAudit = AuditLog::where('action_name', 'DOCUMENT_SENSITIVE_DOWNLOADED')
            ->where('auditable_id', $docId)
            ->firstOrFail();

        $this->withToken($drroToken)->getJson("/api/v1/audit/logs/{$downloadAudit->id}")->assertStatus(200);
        $this->assertDatabaseHas('audit_logs', [
            'action_name' => 'AUDIT_LOG_VIEWED',
            'auditable_id' => $downloadAudit->id,
            'user_id' => $drro->id,
        ]);
    }

    public function test_search_filters_five_reports_integrity_verify_and_exports(): void
    {
        [$auditor, $auditorToken] = $this->createActorWithToken(
            'ROLE_NATIONAL_AUDITOR',
            $this->nationalUnit,
            $this->modmrOrg,
            'auditor.reports@modmr.gov.bd'
        );

        /** @var AuditService $audit */
        $audit = app(AuditService::class);
        $audit->record('USER_LOGIN', User::class, $auditor->id, null, ['auth_method' => 'KEYCLOAK_OIDC'], $auditor, $this->nationalUnit->id);
        $audit->record('ROLE_UPDATED', Role::class, (string) Str::uuid(), ['is_active' => true], ['is_active' => false], $auditor, $this->nationalUnit->id);
        $audit->record('HOUSEHOLD_UPDATED', Household::class, (string) Str::uuid(), ['monthly_income_bdt' => 4000], ['monthly_income_bdt' => 5500], $auditor, $this->khulnaDistrict->id);
        $audit->record('RELIEF_ALLOCATION_APPROVED', 'App\\Modules\\Relief\\Models\\ReliefAllocation', (string) Str::uuid(), ['status' => 'SUBMITTED'], ['status' => 'SANCTIONED'], $auditor, $this->khulnaDistrict->id);

        // Search & filter by module, severity, and organization
        $this->withToken($auditorToken)
            ->getJson('/api/v1/audit/logs?module_code=user_management&severity=HIGH&organization_id=' . $this->modmrOrg->id)
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1);

        // Dashboard & Lookups
        $this->withToken($auditorToken)->getJson('/api/v1/audit/dashboard')->assertStatus(200)->assertJsonStructure(['data' => ['kpis', 'by_module', 'by_event_type', 'by_severity', 'top_users', 'daily_trend', 'integrity']]);
        $this->withToken($auditorToken)->getJson('/api/v1/audit/lookups')->assertStatus(200);

        // All 5 Audit Reports
        $this->withToken($auditorToken)->getJson('/api/v1/audit/reports/user-activity')->assertStatus(200)->assertJsonPath('data.report_type', 'USER_ACTIVITY');
        $this->withToken($auditorToken)->getJson('/api/v1/audit/reports/administrative-activity')->assertStatus(200)->assertJsonPath('data.report_type', 'ADMINISTRATIVE_ACTIVITY');
        $this->withToken($auditorToken)->getJson('/api/v1/audit/reports/record-modification')->assertStatus(200)->assertJsonPath('data.report_type', 'RECORD_MODIFICATION');
        $this->withToken($auditorToken)->getJson('/api/v1/audit/reports/approval-history')->assertStatus(200)->assertJsonPath('data.report_type', 'APPROVAL_HISTORY');
        $this->withToken($auditorToken)->getJson('/api/v1/audit/reports/security-events')->assertStatus(200)->assertJsonPath('data.report_type', 'SECURITY_EVENT');

        // CSV, XLSX, PDF exports
        $csvRes = $this->withToken($auditorToken)->post('/api/v1/audit/export', ['format' => 'CSV', 'report_type' => 'SECURITY_EVENT']);
        $csvRes->assertStatus(200);
        $this->assertNotEmpty($csvRes->headers->get('X-Export-SHA256'));

        $xlsxRes = $this->withToken($auditorToken)->post('/api/v1/audit/export', ['format' => 'XLSX']);
        $xlsxRes->assertStatus(200);
        $this->assertSame('PK', substr((string) $xlsxRes->getContent(), 0, 2));

        $pdfRes = $this->withToken($auditorToken)->post('/api/v1/audit/export', ['format' => 'PDF']);
        $pdfRes->assertStatus(200);
        $this->assertStringStartsWith('%PDF-1.4', (string) $pdfRes->getContent());

        // Integrity verification endpoint
        $verifyRes = $this->withToken($auditorToken)->postJson('/api/v1/audit/integrity/verify')->assertStatus(200);
        $verifyRes->assertJsonPath('data.is_intact', true);
        $this->assertDatabaseHas('audit_logs', ['action_name' => 'AUDIT_LOG_EXPORTED']);
        $this->assertDatabaseHas('audit_logs', ['action_name' => 'AUDIT_INTEGRITY_VERIFIED']);

        // Verify Asia/Dhaka (+06:00) timezone metadata and date range filtering
        $todayDhaka = now('Asia/Dhaka')->toDateString();
        $dashRes = $this->withToken($auditorToken)->getJson('/api/v1/audit/dashboard')->assertStatus(200);
        $dashRes->assertJsonPath('data.timezone', config('app.timezone', 'Asia/Dhaka'));

        $filteredLogs = $this->withToken($auditorToken)
            ->getJson("/api/v1/audit/logs?date_from={$todayDhaka}&date_to={$todayDhaka}")
            ->assertStatus(200);
        $this->assertGreaterThan(0, $filteredLogs->json('meta.total'));
        $firstCreatedAt = $filteredLogs->json('data.0.created_at');
        $this->assertStringEndsWith('+06:00', (string) $firstCreatedAt);
    }

    /**
     * HIGH-05 & HIGH-07: Audit sequence numbers remain strictly monotonic without gaps/forks,
     * and CSV/XLSX exports sanitize spreadsheet formula payloads.
     */
    public function test_high05_high07_audit_monotonic_chain_and_spreadsheet_formula_neutralization(): void
    {
        [$auditor, $auditorToken] = $this->createActorWithToken(
            'ROLE_NATIONAL_AUDITOR',
            $this->nationalUnit,
            $this->modmrOrg,
            'auditor.chain@modmr.gov.bd'
        );

        /** @var AuditService $audit */
        $audit = app(AuditService::class);
        for ($i = 0; $i < 5; $i++) {
            $audit->record(
                'FORMULA_TEST_EVENT_' . $i,
                User::class,
                $auditor->id,
                null,
                ['note' => '=CMD("calc")'],
                $auditor,
                $this->nationalUnit->id,
                ['summary' => '=HYPERLINK("http://evil.example","Click")']
            );
        }

        $verify = $audit->verifyChainIntegrity();
        $this->assertTrue($verify['is_intact']);
        $this->assertSame(0, count($verify['anomalies']));

        $sequences = AuditLog::whereNotNull('sequence_no')->orderBy('sequence_no')->pluck('sequence_no')->all();
        $this->assertSame(count($sequences), count(array_unique($sequences)));

        // Export CSV with formula payload in summary -> apostrophe-prefixed
        $csvRes = $this->withToken($auditorToken)->post('/api/v1/audit/export', ['format' => 'CSV']);
        $csvRes->assertStatus(200);
        $this->assertStringContainsString("'=HYPERLINK", (string) $csvRes->getContent());

        // Build XLSX directly with formula cell -> neutralized inside inlineStr XML
        $xlsxBuilder = app(\App\Modules\Reporting\Services\Exporters\XlsxExportBuilder::class);
        $xlsxBytes = $xlsxBuilder->build([
            'columns' => [['key' => 'formula', 'label_en' => 'Formula']],
            'rows' => [['formula' => '=1+1']],
            'metadata' => [],
        ]);
        $tmpZip = tempnam(sys_get_temp_dir(), 'idms_xlsx_');
        file_put_contents($tmpZip, $xlsxBytes);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmpZip) === true);
        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($tmpZip);

        $this->assertStringContainsString("'=1+1", $sheetXml);
    }
}
