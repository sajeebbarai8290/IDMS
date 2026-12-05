<?php

namespace Tests\Feature\Api\V1;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\AuditLog;
use App\Core\Models\User;
use App\Modules\Beneficiary\Models\Household;
use App\Modules\DamageAssessment\Models\DamageAssessment;
use App\Modules\DamageAssessment\Models\DamageCategory;
use App\Modules\Disaster\Models\DisasterCategory;
use App\Modules\Disaster\Models\DisasterEvent;
use App\Modules\Disaster\Models\DisasterImpact;
use App\Modules\Disaster\Models\DisasterLocation;
use App\Modules\NidVerification\Models\NidVerification;
use App\Modules\Notification\Models\Alert;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectCategory;
use App\Modules\Relief\Models\DistributionPoint;
use App\Modules\Relief\Models\DistributionVoucher;
use App\Modules\Relief\Models\ReliefAllocation;
use App\Modules\Relief\Models\ReliefAllocationItem;
use App\Modules\Relief\Models\ReliefRequisition;
use App\Modules\Reporting\Jobs\GenerateReportExportJob;
use App\Modules\Reporting\Models\ReportConfiguration;
use App\Modules\Reporting\Models\ReportExport;
use App\Modules\Reporting\Models\SituationReport;
use App\Modules\Resource\Models\HumanResourceDeployment;
use App\Modules\Resource\Models\ResourceAsset;
use App\Modules\Response\Models\ResponseOperation;
use App\Modules\UserManagement\Models\Organization;
use App\Modules\Volunteer\Models\Volunteer;
use App\Modules\Volunteer\Models\VolunteerDeployment;
use App\Modules\Warehouse\Models\Commodity;
use App\Modules\Warehouse\Models\Warehouse;
use App\Modules\Warehouse\Models\WarehouseInventory;
use Database\Seeders\AdministrativeUnitSeeder;
use Database\Seeders\ReportingSeeder;
use Database\Seeders\UserManagementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportingModuleTest extends TestCase
{
    use RefreshDatabase;

    protected string $privateKey;
    protected string $cleanX5cCert;
    protected string $kid = 'idms-report-test-key-2026';
    protected string $realm = 'idms-gov-realm';
    protected string $issuer = 'http://localhost:8080/realms/idms-gov-realm';
    protected string $audience = 'idms-backend-api';

    protected AdministrativeUnit $nationalUnit;
    protected AdministrativeUnit $khulnaDistrict;
    protected AdministrativeUnit $barishalDistrict;
    protected AdministrativeUnit $dacopeUpazila;

    protected Organization $ddmOrg;
    protected Organization $khulnaOrg;
    protected Organization $barishalOrg;

    protected DisasterEvent $disasterKhulna;
    protected DisasterEvent $disasterBarishal;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('reports_private');

        $this->seed(AdministrativeUnitSeeder::class);
        $this->seed(UserManagementSeeder::class);
        $this->seed(ReportingSeeder::class);

        $this->nationalUnit = AdministrativeUnit::where('tier_level', 'NATIONAL')->firstOrFail();
        $this->khulnaDistrict = AdministrativeUnit::where('code', '47')->firstOrFail();
        $this->barishalDistrict = AdministrativeUnit::where('code', '10')->firstOrFail();
        $this->dacopeUpazila = AdministrativeUnit::where('code', '12')->firstOrFail();

        $this->ddmOrg = Organization::where('org_code', 'DDM')->first()
            ?? Organization::create([
                'org_code' => 'DDM-TEST',
                'name_en' => 'Department of Disaster Management',
                'name_bn' => 'দুর্যোগ ব্যবস্থাপনা অধিদপ্তর',
                'org_type' => 'DIRECTORATE',
                'tier_level' => 'DIRECTORATE',
                'administrative_unit_id' => $this->nationalUnit->id,
                'is_active' => true,
            ]);

        $this->khulnaOrg = Organization::create([
            'org_code' => 'ORG-KHL-DIST',
            'name_en' => 'Khulna District DDMC',
            'name_bn' => 'খুলনা জেলা ডিডিএমসি',
            'org_type' => 'DISTRICT_ADMIN',
            'tier_level' => 'DISTRICT',
            'administrative_unit_id' => $this->khulnaDistrict->id,
            'is_active' => true,
        ]);

        $this->barishalOrg = Organization::create([
            'org_code' => 'ORG-BAR-DIST',
            'name_en' => 'Barishal District DDMC',
            'name_bn' => 'বরিশাল জেলা ডিডিএমসি',
            'org_type' => 'DISTRICT_ADMIN',
            'tier_level' => 'DISTRICT',
            'administrative_unit_id' => $this->barishalDistrict->id,
            'is_active' => true,
        ]);

        $this->seedKeycloakKeypair();
        $this->seedCrossModuleDataset();
    }

    protected function seedKeycloakKeypair(): void
    {
        $configPath = null;
        foreach ([
            'C:/wamp64/bin/php/php8.4.15/extras/ssl/openssl.cnf',
            'C:/wamp64/bin/php/php8.3.28/extras/ssl/openssl.cnf',
            'C:/wamp64/bin/apache/apache2.4.63/conf/openssl.cnf',
        ] as $candidate) {
            if (file_exists($candidate)) {
                $configPath = $candidate;
                putenv("OPENSSL_CONF={$candidate}");
                break;
            }
        }

        $sslOpts = $configPath ? ['config' => $configPath] : [];
        $res = openssl_pkey_new(array_merge($sslOpts, [
            'digest_alg' => 'sha256',
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]));
        $privKey = '';
        openssl_pkey_export($res, $privKey, null, $sslOpts);
        $this->privateKey = $privKey;

        $csr = openssl_csr_new([
            'countryName' => 'BD',
            'organizationName' => 'MoDMR',
            'commonName' => 'idms-test.modmr.gov.bd',
        ], $res, $sslOpts);
        $x509 = openssl_csr_sign($csr, null, $res, 365, $sslOpts);
        $certOut = '';
        openssl_x509_export($x509, $certOut);
        $this->cleanX5cCert = str_replace(
            ["-----BEGIN CERTIFICATE-----", "-----END CERTIFICATE-----", "\r", "\n"],
            '',
            $certOut
        );

        Cache::put("keycloak:jwks:{$this->realm}", [[
            'kid' => $this->kid,
            'kty' => 'RSA',
            'alg' => 'RS256',
            'use' => 'sig',
            'x5c' => [$this->cleanX5cCert],
        ]], 3600);
    }

    protected function seedCrossModuleDataset(): void
    {
        $actor = User::create([
            'keycloak_sub' => (string) Str::uuid(),
            'email' => 'seed.officer@modmr.gov.bd',
            'full_name_en' => 'Seed Officer',
            'full_name_bn' => 'সিড কর্মকর্তা',
            'role_code' => 'ROLE_MINISTRY_EXECUTIVE',
            'administrative_unit_id' => $this->nationalUnit->id,
            'organization_id' => $this->ddmOrg->id,
            'is_active' => true,
            'account_status' => User::STATUS_ACTIVE,
        ]);

        $catCyclone = DisasterCategory::create([
            'code' => 'CYCLONE',
            'name_en' => 'Cyclone',
            'name_bn' => 'ঘূর্ণিঝড়',
            'is_active' => true,
        ]);

        $this->disasterKhulna = DisasterEvent::create([
            'category_id' => $catCyclone->id,
            'disaster_code' => 'CYC-KHL-2026',
            'name_en' => 'Cyclone Khulna Test',
            'name_bn' => 'ঘূর্ণিঝড় খুলনা টেস্ট',
            'disaster_type' => 'CYCLONE',
            'severity_level' => 'GREAT_DANGER',
            'lifecycle_phase' => DisasterEvent::PHASE_ACTIVE,
            'declaration_date' => now()->subDays(5),
            'is_national' => false,
            'is_emergency_declared' => true,
            'created_by' => $actor->id,
        ]);

        DisasterLocation::create([
            'disaster_event_id' => $this->disasterKhulna->id,
            'administrative_unit_id' => $this->khulnaDistrict->id,
        ]);

        DisasterImpact::create([
            'disaster_event_id' => $this->disasterKhulna->id,
            'affected_population' => 15000,
            'affected_households' => 3200,
            'total_economic_loss_bdt' => 5000000.00,
        ]);

        $this->disasterBarishal = DisasterEvent::create([
            'category_id' => $catCyclone->id,
            'disaster_code' => 'CYC-BAR-2026',
            'name_en' => 'Cyclone Barishal Test',
            'name_bn' => 'ঘূর্ণিঝড় বরিশাল টেস্ট',
            'disaster_type' => 'CYCLONE',
            'severity_level' => 'WARNING',
            'lifecycle_phase' => DisasterEvent::PHASE_REPORTED,
            'declaration_date' => now()->subDays(2),
            'is_national' => false,
            'is_emergency_declared' => false,
            'created_by' => $actor->id,
        ]);

        DisasterLocation::create([
            'disaster_event_id' => $this->disasterBarishal->id,
            'administrative_unit_id' => $this->barishalDistrict->id,
        ]);

        // Households (Khulna Approved + Barishal Draft)
        $hhKhulna = Household::create([
            'household_code' => 'HH-KHL-001',
            'administrative_unit_id' => $this->dacopeUpazila->id,
            'hoh_name_en' => 'Rahim Uddin',
            'hoh_name_bn' => 'রহিম উদ্দিন',
            'hoh_nid_hash' => hash('sha256', '1990123456789'),
            'hoh_nid_encrypted' => 'enc-nid-khl',
            'hoh_nid_masked' => '1990********89',
            'family_member_count' => 5,
            'vulnerability_score' => 78.5,
            'is_female_headed' => true,
            'verification_status' => 'APPROVED',
            'nid_verified' => true,
            'created_by' => $actor->id,
        ]);

        Household::create([
            'household_code' => 'HH-BAR-001',
            'administrative_unit_id' => $this->barishalDistrict->id,
            'hoh_name_en' => 'Karim Mia',
            'hoh_name_bn' => 'করিম মিয়া',
            'hoh_nid_hash' => hash('sha256', '1991123456789'),
            'hoh_nid_encrypted' => 'enc-nid-bar',
            'hoh_nid_masked' => '1991********89',
            'family_member_count' => 4,
            'vulnerability_score' => 55.0,
            'verification_status' => 'DRAFT',
            'nid_verified' => false,
            'created_by' => $actor->id,
        ]);

        // Warehouse, Commodity, Relief Requisition, Allocation, Distribution Voucher
        $wh = Warehouse::create([
            'administrative_unit_id' => $this->khulnaDistrict->id,
            'warehouse_code' => 'WH-KHL-01',
            'warehouse_name' => 'Khulna CSD',
            'tier' => 'DISTRICT',
            'capacity_mt' => 500,
            'is_active' => true,
            'created_by' => $actor->id,
        ]);

        $commodity = Commodity::create([
            'commodity_code' => 'RICE-GR',
            'name_en' => 'GR Rice',
            'name_bn' => 'জিআর চাল',
            'category' => 'FOOD',
            'unit_of_measure' => 'KG',
            'minimum_stock_level' => 100,
            'is_active' => true,
        ]);

        WarehouseInventory::create([
            'warehouse_id' => $wh->id,
            'commodity_id' => $commodity->id,
            'batch_number' => 'BATCH-01',
            'current_quantity' => 1000,
            'reserved_quantity' => 200,
            'status' => 'ACTIVE',
        ]);

        $req = ReliefRequisition::create([
            'disaster_event_id' => $this->disasterKhulna->id,
            'administrative_unit_id' => $this->dacopeUpazila->id,
            'requisition_no' => 'REQ-KHL-01',
            'requesting_organization' => 'Khulna District DDMC',
            'estimated_beneficiaries' => 200,
            'priority' => 'HIGH',
            'request_date' => now()->toDateString(),
            'status' => ReliefRequisition::STATUS_APPROVED,
            'created_by' => $actor->id,
        ]);

        $alloc = ReliefAllocation::create([
            'relief_requisition_id' => $req->id,
            'disaster_event_id' => $this->disasterKhulna->id,
            'administrative_unit_id' => $this->dacopeUpazila->id,
            'warehouse_id' => $wh->id,
            'allocation_order_no' => 'ALLOC-KHL-01',
            'status' => ReliefAllocation::STATUS_DISPATCHED,
            'created_by' => $actor->id,
        ]);

        $allocItem = ReliefAllocationItem::create([
            'relief_allocation_id' => $alloc->id,
            'commodity_id' => $commodity->id,
            'quantity_allocated' => 500,
            'quantity_distributed' => 250,
        ]);

        $distPoint = DistributionPoint::create([
            'administrative_unit_id' => $this->dacopeUpazila->id,
            'point_code' => 'DP-DAC-01',
            'point_name' => 'Dacope Center',
            'is_active' => true,
        ]);

        DistributionVoucher::create([
            'relief_allocation_item_id' => $allocItem->id,
            'household_id' => $hhKhulna->id,
            'distribution_point_id' => $distPoint->id,
            'voucher_no' => 'VCH-KHL-01',
            'idempotency_key' => (string) Str::uuid(),
            'quantity_disbursed' => 250,
            'verification_method' => 'OTP',
            'distributed_by' => $actor->id,
            'distributed_at' => now()->subDay(),
            'verified_by_tag_officer' => $actor->id,
            'verified_at' => now()->subDay(),
            'is_voided' => false,
        ]);

        // Damage Assessments: 1 Verified in Khulna (100,000 BDT) + 1 Draft in Khulna (999,999 BDT) + 1 Verified in Barishal (50,000 BDT)
        DamageCategory::create([
            'code' => 'HOUSING',
            'name_en' => 'Housing',
            'name_bn' => 'বাসস্থান',
            'is_active' => true,
        ]);

        DamageAssessment::create([
            'disaster_event_id' => $this->disasterKhulna->id,
            'administrative_unit_id' => $this->dacopeUpazila->id,
            'd_form_code' => 'DF-KHL-VER-01',
            'assessment_type' => 'PRELIMINARY_D_FORM',
            'assessment_date' => now()->toDateString(),
            'assessing_organization' => 'Khulna District DDMC',
            'assessor_name' => 'Field Assessor',
            'severity_level' => 'SEVERE',
            'affected_households' => 50,
            'total_estimated_loss_bdt' => 100000.00,
            'verification_status' => DamageAssessment::STATUS_VERIFIED,
            'created_by' => $actor->id,
        ]);

        DamageAssessment::create([
            'disaster_event_id' => $this->disasterKhulna->id,
            'administrative_unit_id' => $this->dacopeUpazila->id,
            'd_form_code' => 'DF-KHL-DFT-02',
            'assessment_type' => 'PRELIMINARY_D_FORM',
            'assessment_date' => now()->toDateString(),
            'assessing_organization' => 'Khulna District DDMC',
            'assessor_name' => 'Field Assessor',
            'severity_level' => 'MODERATE',
            'affected_households' => 200,
            'total_estimated_loss_bdt' => 999999.00,
            'verification_status' => DamageAssessment::STATUS_DRAFT,
            'created_by' => $actor->id,
        ]);

        DamageAssessment::create([
            'disaster_event_id' => $this->disasterBarishal->id,
            'administrative_unit_id' => $this->barishalDistrict->id,
            'd_form_code' => 'DF-BAR-APP-01',
            'assessment_type' => 'PRELIMINARY_D_FORM',
            'assessment_date' => now()->toDateString(),
            'assessing_organization' => 'Barishal District DDMC',
            'assessor_name' => 'Barishal Assessor',
            'severity_level' => 'MODERATE',
            'affected_households' => 25,
            'total_estimated_loss_bdt' => 50000.00,
            'verification_status' => DamageAssessment::STATUS_APPROVED,
            'created_by' => $actor->id,
        ]);

        // Resource, Volunteer, Project, Response Operation
        ResourceAsset::create([
            'administrative_unit_id' => $this->khulnaDistrict->id,
            'asset_code' => 'RES-BOAT-01',
            'asset_type' => 'BOAT',
            'name_en' => 'Rescue Boat 01',
            'name_bn' => 'উদ্ধার নৌকা ০১',
            'status' => ResourceAsset::STATUS_AVAILABLE,
            'is_active' => true,
            'created_by' => $actor->id,
        ]);

        HumanResourceDeployment::create([
            'disaster_event_id' => $this->disasterKhulna->id,
            'administrative_unit_id' => $this->khulnaDistrict->id,
            'deployment_no' => 'HRD-KHL-01',
            'personnel_name' => 'Engr. Karim',
            'assigned_duty' => 'Shelter Inspection',
            'deployment_start_date' => now()->subDays(2)->toDateString(),
            'availability_status' => HumanResourceDeployment::STATUS_ASSIGNED,
            'assigned_by' => $actor->id,
        ]);

        $volKhulna = Volunteer::create([
            'volunteer_code' => 'VOL-KHL-01',
            'administrative_unit_id' => $this->khulnaDistrict->id,
            'full_name_en' => 'Sajib Hasan',
            'full_name_bn' => 'সজীব হাসান',
            'mobile_encrypted' => 'enc-mob',
            'mobile_masked' => '+88017XXXX1234',
            'emergency_contact_name' => 'Father',
            'emergency_contact_encrypted' => 'enc-emg',
            'emergency_contact_masked' => '+88018XXXX5678',
            'overall_verification_status' => Volunteer::VERIFICATION_STATUS_VERIFIED,
            'availability_status' => Volunteer::AVAILABILITY_AVAILABLE,
            'created_by' => $actor->id,
        ]);

        VolunteerDeployment::create([
            'deployment_no' => 'VDEP-KHL-01',
            'volunteer_id' => $volKhulna->id,
            'disaster_event_id' => $this->disasterKhulna->id,
            'administrative_unit_id' => $this->khulnaDistrict->id,
            'deployment_location' => 'Dacope Shelter 01',
            'assigned_role' => 'FIRST_AID',
            'assigned_duties' => 'Evacuation support',
            'start_date' => now()->subDays(2)->toDateString(),
            'supervisor_name' => 'PIO Dacope',
            'deployment_status' => VolunteerDeployment::STATUS_ACTIVE,
            'assigned_by' => $actor->id,
        ]);

        $projCat = ProjectCategory::create([
            'code' => 'DRR',
            'name_en' => 'DRR',
            'name_bn' => 'দুর্যোগ ঝুঁকি হ্রাস',
            'is_active' => true,
        ]);

        Project::create([
            'category_id' => $projCat->id,
            'disaster_event_id' => $this->disasterKhulna->id,
            'administrative_unit_id' => $this->khulnaDistrict->id,
            'project_code' => 'PRJ-KHL-01',
            'title_en' => 'Embankment Repair',
            'title_bn' => 'বেড়িবাঁধ মেরামত',
            'implementing_organization' => 'Khulna District DDMC',
            'project_manager_name' => 'Engr. Hasan',
            'funding_source' => 'GoB',
            'approved_budget_bdt' => 2000000,
            'expenditure_bdt' => 800000,
            'physical_progress_pct' => 45,
            'start_date' => now()->subDays(10)->toDateString(),
            'expected_end_date' => now()->addMonths(3)->toDateString(),
            'status' => Project::STATUS_ONGOING,
            'created_by' => $actor->id,
        ]);

        ResponseOperation::create([
            'disaster_event_id' => $this->disasterKhulna->id,
            'administrative_unit_id' => $this->khulnaDistrict->id,
            'operation_no' => 'OPS-KHL-01',
            'title_en' => 'Dacope Emergency SAR',
            'status' => ResponseOperation::STATUS_ONGOING,
            'priority' => 'HIGH',
            'start_date' => now()->subDays(4)->toDateString(),
            'lead_organization' => 'Khulna District DDMC',
            'created_by' => $actor->id,
        ]);
    }

    protected function createToken(array $payloadOverrides = []): string
    {
        $header = ['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $this->kid];
        $now = time();
        $payload = array_merge([
            'iss' => $this->issuer,
            'sub' => (string) Str::uuid(),
            'aud' => $this->audience,
            'exp' => $now + 3600,
            'iat' => $now,
            'preferred_username' => 'rep_officer',
            'email' => 'rep.officer@modmr.gov.bd',
            'name' => 'Reporting Officer',
            'roles' => ['ROLE_MINISTRY_EXECUTIVE'],
            'administrative_profile' => [
                'tier_level' => 'NATIONAL',
                'scope_id' => $this->nationalUnit->id,
                'ancestry_path' => '/',
            ],
        ], $payloadOverrides);

        $h = $this->b64(json_encode($header));
        $p = $this->b64(json_encode($payload));
        $sig = '';
        openssl_sign("{$h}.{$p}", $sig, $this->privateKey, OPENSSL_ALGO_SHA256);

        return "{$h}.{$p}." . $this->b64($sig);
    }

    protected function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public function test_unauthenticated_reporting_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/reports/dashboard')->assertStatus(401);
        $this->getJson('/api/v1/reports/geographical')->assertStatus(401);
        $this->getJson('/api/v1/reports/sitreps')->assertStatus(401);
    }

    public function test_national_dashboard_aggregates_all_modules_and_separates_verified_vs_unverified_damage(): void
    {
        $token = $this->createToken();

        $res = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/reports/dashboard');

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.kpis.total_disasters', 2)
            ->assertJsonPath('data.kpis.total_households', 2)
            ->assertJsonPath('data.kpis.approved_households', 1)
            ->assertJsonPath('data.kpis.verified_damage_loss_bdt', 150000)
            ->assertJsonPath('data.kpis.unverified_damage_loss_bdt', 999999)
            ->assertJsonPath('data.modules.relief.total_distributed_qty', 250)
            ->assertJsonPath('data.modules.warehouse.available_stock_qty', 800)
            ->assertJsonPath('data.modules.resource.available', 1)
            ->assertJsonPath('data.modules.resource.active_human_deployments', 1)
            ->assertJsonPath('data.modules.volunteer.total_volunteers', 1)
            ->assertJsonPath('data.modules.volunteer.active_deployments', 1)
            ->assertJsonPath('data.modules.project.ongoing', 1)
            ->assertJsonPath('data.modules.response.active_or_ongoing', 1);

        $notices = collect($res->json('data.completeness_notices'))->pluck('code')->all();
        $this->assertContains('UNVERIFIED_DAMAGE_ESTIMATES_EXCLUDED', $notices);
        $this->assertContains('MISSING_DISASTER_IMPACT_SUMMARY', $notices);
    }

    public function test_jurisdiction_isolation_and_cross_organization_aggregation_blocking(): void
    {
        $khulnaToken = $this->createToken([
            'preferred_username' => 'drro_khulna',
            'email' => 'drro.khulna@modmr.gov.bd',
            'roles' => ['ROLE_DRRO'],
            'administrative_profile' => [
                'tier_level' => 'DISTRICT',
                'scope_id' => $this->khulnaDistrict->id,
                'ancestry_path' => $this->khulnaDistrict->ancestry_path,
            ],
        ]);

        // Khulna DRRO sees ONLY Khulna data (100,000 verified damage, not Barishal's 50,000)
        $res = $this->withHeader('Authorization', "Bearer {$khulnaToken}")
            ->getJson('/api/v1/reports/dashboard');

        $res->assertStatus(200)
            ->assertJsonPath('data.kpis.total_households', 1)
            ->assertJsonPath('data.kpis.verified_damage_loss_bdt', 100000);

        // Attempt to query Barishal administrative unit -> 403 Forbidden
        $this->withHeader('Authorization', "Bearer {$khulnaToken}")
            ->getJson('/api/v1/reports/dashboard?administrative_unit_id=' . $this->barishalDistrict->id)
            ->assertStatus(403);

        // Attempt cross-organization aggregation (Barishal org) -> 403 Forbidden
        $this->withHeader('Authorization', "Bearer {$khulnaToken}")
            ->getJson('/api/v1/reports/dashboard?organization_id=' . $this->barishalOrg->id)
            ->assertStatus(403);
    }

    public function test_external_partner_receives_anonymized_aggregates_only_and_cannot_save_configs(): void
    {
        $partnerToken = $this->createToken([
            'preferred_username' => 'un_partner',
            'email' => 'observer@wfp.org',
            'roles' => ['ROLE_EXTERNAL_PARTNER'],
            'administrative_profile' => [
                'tier_level' => 'NATIONAL',
                'scope_id' => $this->nationalUnit->id,
                'ancestry_path' => '/',
            ],
        ]);

        // Schema catalog strips household_code and hoh_name_en for external partners
        $schemaRes = $this->withHeader('Authorization', "Bearer {$partnerToken}")
            ->getJson('/api/v1/reports/builder/schema');
        $schemaRes->assertStatus(200);
        $beneKeys = collect($schemaRes->json('data.report_types.BENEFICIARY_VULNERABILITY.columns'))->pluck('key')->all();
        $this->assertNotContains('household_code', $beneKeys);
        $this->assertNotContains('hoh_name_en', $beneKeys);

        // Preview beneficiary report returns only APPROVED rows and zero personal codes/names
        $previewRes = $this->withHeader('Authorization', "Bearer {$partnerToken}")
            ->postJson('/api/v1/reports/builder/preview', [
                'report_type' => 'BENEFICIARY_VULNERABILITY',
            ]);
        $previewRes->assertStatus(200)
            ->assertJsonPath('data.total_rows', 1)
            ->assertJsonPath('data.metadata.scope.is_external_partner_anonymized', true);
        $firstRow = $previewRes->json('data.rows.0');
        $this->assertArrayNotHasKey('household_code', $firstRow);
        $this->assertArrayNotHasKey('hoh_name_en', $firstRow);

        // External partner cannot save report configurations
        $this->withHeader('Authorization', "Bearer {$partnerToken}")
            ->postJson('/api/v1/reports/configurations', [
                'title_en' => 'Unauthorized Save',
                'title_bn' => 'অননুমোদিত',
                'report_type' => 'EXECUTIVE_SUMMARY',
                'selected_columns' => ['module'],
            ])
            ->assertStatus(403);
    }

    public function test_geographical_and_time_based_analytics_with_historical_comparison(): void
    {
        $token = $this->createToken();

        $geoDivRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/reports/geographical?tier_level=DIVISION');

        $geoDivRes->assertStatus(200)
            ->assertJsonPath('data.tier_level', 'DIVISION')
            ->assertJsonPath('data.totals.verified_damage_loss_bdt', 150000);

        $geoDistRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/reports/geographical?tier_level=DISTRICT');

        $geoDistRes->assertStatus(200)
            ->assertJsonPath('data.tier_level', 'DISTRICT')
            ->assertJsonPath('data.totals.verified_damage_loss_bdt', 100000);

        $timeRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/reports/time-series?time_granularity=DAILY');

        $timeRes->assertStatus(200)
            ->assertJsonPath('data.granularity', 'DAILY')
            ->assertJsonStructure([
                'data' => [
                    'series',
                    'historical_comparison' => [
                        'disasters_count' => ['current', 'previous', 'delta', 'pct_change'],
                        'vouchers_issued' => ['current', 'previous', 'delta', 'pct_change'],
                        'verified_damage_loss_bdt' => ['current', 'previous', 'delta', 'pct_change'],
                    ],
                ],
            ]);
    }

    public function test_report_builder_save_run_and_multi_format_exports_including_queued_job(): void
    {
        $token = $this->createToken();

        // 1. Save reusable configuration
        $saveRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/reports/configurations', [
                'title_en' => 'Khulna Damage Verification Audit',
                'title_bn' => 'খুলনা ক্ষয়ক্ষতি যাচাই নিরীক্ষা',
                'report_type' => 'DAMAGE_ASSESSMENT',
                'selected_columns' => ['d_form_code', 'verification_status', 'total_estimated_loss_bdt'],
                'filters' => ['administrative_unit_id' => $this->khulnaDistrict->id],
                'visibility' => 'ORGANIZATION',
            ]);
        $saveRes->assertStatus(201);
        $configId = $saveRes->json('data.id');

        // 2. Synchronous exports for all 4 formats: PDF, XLSX, CSV, DOCX
        foreach (['PDF', 'XLSX', 'CSV', 'DOCX'] as $fmt) {
            $expRes = $this->withHeader('Authorization', "Bearer {$token}")
                ->postJson('/api/v1/reports/exports', [
                    'report_type' => 'DAMAGE_ASSESSMENT',
                    'format' => $fmt,
                    'report_configuration_id' => $configId,
                    'filters' => ['administrative_unit_id' => $this->khulnaDistrict->id],
                ]);
            $expRes->assertStatus(201)
                ->assertJsonPath('data.status', 'COMPLETED')
                ->assertJsonPath('data.format', $fmt);

            $expId = $expRes->json('data.id');
            $dlRes = $this->withHeader('Authorization', "Bearer {$token}")
                ->get("/api/v1/reports/exports/{$expId}/download");
            $dlRes->assertStatus(200);
        }

        // 3. Queued async export dispatches GenerateReportExportJob
        Queue::fake();
        $asyncRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/reports/exports', [
                'report_type' => 'EXECUTIVE_SUMMARY',
                'format' => 'XLSX',
                'async' => true,
            ]);
        $asyncRes->assertStatus(202)
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.is_async', true);

        Queue::assertPushed(GenerateReportExportJob::class);

        // Verify audit trail captured exports & config creation
        $this->assertTrue(AuditLog::where('action_name', 'REPORT_CONFIGURATION_CREATED')->exists());
        $this->assertTrue(AuditLog::where('action_name', 'REPORT_EXPORT_DOWNLOADED')->exists());
    }

    public function test_sitrep_generation_and_role_authorization(): void
    {
        // National Auditor can view SitReps & export analytics, but CANNOT generate SitReps
        $auditorToken = $this->createToken([
            'preferred_username' => 'natl_auditor',
            'email' => 'auditor@modmr.gov.bd',
            'roles' => ['ROLE_NATIONAL_AUDITOR'],
        ]);

        $this->withHeader('Authorization', "Bearer {$auditorToken}")
            ->postJson('/api/v1/reports/sitreps/generate', ['period_type' => 'DAILY'])
            ->assertStatus(403);

        // Field enumerator cannot export analytics
        $fieldToken = $this->createToken([
            'preferred_username' => 'field_enum',
            'email' => 'field@modmr.gov.bd',
            'roles' => ['ROLE_FIELD_ENUMERATOR'],
            'administrative_profile' => [
                'tier_level' => 'UPAZILA',
                'scope_id' => $this->dacopeUpazila->id,
                'ancestry_path' => $this->dacopeUpazila->ancestry_path,
            ],
        ]);
        $this->withHeader('Authorization', "Bearer {$fieldToken}")
            ->postJson('/api/v1/reports/exports', [
                'report_type' => 'EXECUTIVE_SUMMARY',
                'format' => 'CSV',
            ])
            ->assertStatus(403);

        // Ministry Executive generates Daily SitRep successfully
        $execToken = $this->createToken();
        $genRes = $this->withHeader('Authorization', "Bearer {$execToken}")
            ->postJson('/api/v1/reports/sitreps/generate', [
                'period_type' => 'DAILY',
                'disaster_event_id' => $this->disasterKhulna->id,
                'publish' => true,
            ]);

        $genRes->assertStatus(201)
            ->assertJsonPath('data.status', 'PUBLISHED')
            ->assertJsonPath('data.period_type', 'DAILY');

        $this->assertDatabaseHas((new SituationReport())->getTable(), [
            'sitrep_no' => $genRes->json('data.sitrep_no'),
            'status' => 'PUBLISHED',
        ]);
    }

    public function test_configuration_crud_update_delete_validation_and_private_export_idor_protection(): void
    {
        $ownerToken = $this->createToken([
            'sub' => '11111111-1111-4111-8111-111111111111',
            'preferred_username' => 'drro_khulna',
            'email' => 'drro.khulna@modmr.gov.bd',
            'roles' => ['ROLE_DRRO'],
            'administrative_profile' => [
                'tier_level' => 'DISTRICT',
                'scope_id' => $this->khulnaDistrict->id,
                'ancestry_path' => $this->khulnaDistrict->ancestry_path,
            ],
        ]);

        // Invalid UUID and invalid date range return 422 cleanly (never 500)
        $this->withHeader('Authorization', "Bearer {$ownerToken}")
            ->getJson('/api/v1/reports/dashboard?administrative_unit_id=not-a-uuid')
            ->assertStatus(422);

        $this->withHeader('Authorization', "Bearer {$ownerToken}")
            ->getJson('/api/v1/reports/time-series?date_from=2026-11-28&date_to=2026-11-01')
            ->assertStatus(422);

        // Disaster category string code filtering works safely without UUID cast errors
        $this->withHeader('Authorization', "Bearer {$ownerToken}")
            ->getJson('/api/v1/reports/dashboard?disaster_category=CYCLONE')
            ->assertStatus(200)
            ->assertJsonPath('data.kpis.total_disasters', 1);

        // Create private config -> Update -> Verify -> Export by another user blocked (403) -> Delete
        $createRes = $this->withHeader('Authorization', "Bearer {$ownerToken}")
            ->postJson('/api/v1/reports/configurations', [
                'title_en' => 'Private Khulna Config',
                'title_bn' => 'খুলনা ব্যক্তিগত কনফিগ',
                'report_type' => 'DAMAGE_ASSESSMENT',
                'selected_columns' => ['d_form_code', 'verification_status'],
                'visibility' => 'PRIVATE',
            ]);
        $createRes->assertStatus(201);
        $cfgId = $createRes->json('data.id');

        $this->withHeader('Authorization', "Bearer {$ownerToken}")
            ->putJson("/api/v1/reports/configurations/{$cfgId}", [
                'title_en' => 'Private Khulna Config Updated',
                'title_bn' => 'খুলনা ব্যক্তিগত কনফিগ হালনাগাদ',
                'report_type' => 'DAMAGE_ASSESSMENT',
                'selected_columns' => ['d_form_code', 'verification_status', 'total_estimated_loss_bdt'],
                'visibility' => 'PRIVATE',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.title_en', 'Private Khulna Config Updated');

        $otherToken = $this->createToken([
            'sub' => '22222222-2222-4222-8222-222222222222',
            'preferred_username' => 'uno_dacope',
            'email' => 'uno.dacope@modmr.gov.bd',
            'roles' => ['ROLE_UNO'],
            'administrative_profile' => [
                'tier_level' => 'UPAZILA',
                'scope_id' => $this->dacopeUpazila->id,
                'ancestry_path' => $this->dacopeUpazila->ancestry_path,
            ],
        ]);

        // Another user cannot view or export someone else's PRIVATE report configuration
        $this->withHeader('Authorization', "Bearer {$otherToken}")
            ->getJson("/api/v1/reports/configurations/{$cfgId}")
            ->assertStatus(403);

        $this->withHeader('Authorization', "Bearer {$otherToken}")
            ->postJson('/api/v1/reports/exports', [
                'report_type' => 'DAMAGE_ASSESSMENT',
                'format' => 'CSV',
                'report_configuration_id' => $cfgId,
            ])
            ->assertStatus(403);

        // Owner deletes configuration
        $this->withHeader('Authorization', "Bearer {$ownerToken}")
            ->deleteJson("/api/v1/reports/configurations/{$cfgId}")
            ->assertStatus(200);
    }

    public function test_central_dashboard_role_based_personas_and_12_operational_dimensions(): void
    {
        $hhKhulna = Household::where('household_code', 'HH-KHL-001')->firstOrFail();

        NidVerification::create([
            'household_id' => $hhKhulna->id,
            'administrative_unit_id' => $this->dacopeUpazila->id,
            'nid_hash' => hash('sha256', '1990123456789'),
            'nid_masked' => '1990********89',
            'submitted_name_en' => 'Rahim Uddin',
            'verification_status' => NidVerification::STATUS_VERIFIED,
            'verification_reference' => 'NID-REF-001',
            'provider_code' => 'MOCK_NID_GATEWAY',
            'is_mock' => true,
            'attempt_count' => 1,
        ]);

        NidVerification::create([
            'household_id' => $hhKhulna->id,
            'administrative_unit_id' => $this->dacopeUpazila->id,
            'nid_hash' => hash('sha256', '1992123456789'),
            'nid_masked' => '1992********89',
            'submitted_name_en' => 'Pending Member',
            'verification_status' => NidVerification::STATUS_MANUAL_REVIEW_REQUIRED,
            'verification_reference' => 'NID-REF-002',
            'provider_code' => 'MOCK_NID_GATEWAY',
            'is_mock' => true,
            'attempt_count' => 1,
        ]);

        Alert::create([
            'alert_no' => 'ALT-TEST-001',
            'category' => 'DISASTER',
            'severity' => 'CRITICAL',
            'status' => Alert::STATUS_ACTIVE,
            'title_bn' => 'সতর্কবার্তা',
            'title_en' => 'Cyclone Buffer Alert',
            'message_bn' => 'খুলনা অঞ্চলে জরুরি প্রস্তুতি',
            'message_en' => 'Emergency readiness alert in Khulna',
            'source_module' => 'DISASTER',
            'administrative_unit_id' => $this->khulnaDistrict->id,
            'idempotency_key' => (string) Str::uuid(),
            'triggered_at' => now(),
        ]);

        $khulnaDivision = AdministrativeUnit::where('tier_level', 'DIVISION')->where('code', '40')->firstOrFail();
        $chalnaUnion = AdministrativeUnit::where('tier_level', 'UNION')->where('code', '35')->firstOrFail();

        // 1. Ministry Administrator -> NATIONAL / DIVISION breakdown
        $ministryToken = $this->createToken([
            'roles' => ['ROLE_MINISTRY_EXECUTIVE'],
        ]);
        $minRes = $this->withHeader('Authorization', "Bearer {$ministryToken}")
            ->getJson('/api/v1/reports/central-dashboard');
        $minRes->assertStatus(200)
            ->assertJsonPath('data.role_profile.persona', 'MINISTRY_ADMIN')
            ->assertJsonPath('data.subordinate_breakdown.tier_level', 'DIVISION')
            ->assertJsonPath('data.kpis.total_disasters', 2)
            ->assertJsonPath('data.kpis.active_disasters', 2)
            ->assertJsonPath('data.kpis.affected_population', 15000)
            ->assertJsonPath('data.kpis.nid_total_requests', 2)
            ->assertJsonPath('data.kpis.nid_verified_total', 1)
            ->assertJsonPath('data.kpis.nid_verification_rate_pct', 50)
            ->assertJsonPath('data.realtime_indicators.indicators.active_system_alerts', 1)
            ->assertJsonPath('data.ai_insights.governance.autonomous_decision_allowed', false)
            ->assertJsonPath('data.ai_insights.governance.advisory_status', 'DRAFT_ADVISORY')
            ->assertJsonStructure([
                'data' => [
                    'role_profile',
                    'kpis',
                    'modules' => ['disaster', 'beneficiary', 'nid', 'relief', 'damage', 'resource', 'warehouse', 'volunteer', 'project', 'response'],
                    'subordinate_breakdown' => ['tier_level', 'rows', 'totals'],
                    'gis_summary' => ['heatmap_points', 'disaster_markers', 'warehouse_markers'],
                    'realtime_indicators' => ['checked_at', 'database_status', 'indicators', 'recent_alerts'],
                    'ai_insights' => ['model_version', 'governance', 'insights'],
                    'role_focus_panels',
                ],
            ]);

        // 2. Divisional Officer -> DIVISIONAL_OFFICER / DISTRICT breakdown
        $divToken = $this->createToken([
            'preferred_username' => 'div_khulna',
            'email' => 'div.khulna@modmr.gov.bd',
            'roles' => ['ROLE_DIVISIONAL_COMMISSIONER'],
            'administrative_profile' => [
                'tier_level' => 'DIVISION',
                'scope_id' => $khulnaDivision->id,
                'ancestry_path' => $khulnaDivision->ancestry_path,
            ],
        ]);
        $this->withHeader('Authorization', "Bearer {$divToken}")
            ->getJson('/api/v1/reports/central-dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.role_profile.persona', 'DIVISIONAL_OFFICER')
            ->assertJsonPath('data.subordinate_breakdown.tier_level', 'DISTRICT');

        // 3. District Officer -> DISTRICT_OFFICER / UPAZILA breakdown
        $distToken = $this->createToken([
            'preferred_username' => 'drro_khulna_dash',
            'email' => 'drro.dash@modmr.gov.bd',
            'roles' => ['ROLE_DRRO'],
            'administrative_profile' => [
                'tier_level' => 'DISTRICT',
                'scope_id' => $this->khulnaDistrict->id,
                'ancestry_path' => $this->khulnaDistrict->ancestry_path,
            ],
        ]);
        $this->withHeader('Authorization', "Bearer {$distToken}")
            ->getJson('/api/v1/reports/central-dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.role_profile.persona', 'DISTRICT_OFFICER')
            ->assertJsonPath('data.subordinate_breakdown.tier_level', 'UPAZILA');

        // 4. Upazila Officer -> UPAZILA_OFFICER / UNION breakdown
        $upzToken = $this->createToken([
            'preferred_username' => 'uno_dacope_dash',
            'email' => 'uno.dash@modmr.gov.bd',
            'roles' => ['ROLE_UNO'],
            'administrative_profile' => [
                'tier_level' => 'UPAZILA',
                'scope_id' => $this->dacopeUpazila->id,
                'ancestry_path' => $this->dacopeUpazila->ancestry_path,
            ],
        ]);
        $this->withHeader('Authorization', "Bearer {$upzToken}")
            ->getJson('/api/v1/reports/central-dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.role_profile.persona', 'UPAZILA_OFFICER')
            ->assertJsonPath('data.subordinate_breakdown.tier_level', 'UNION');

        // 5. Field Officer -> FIELD_OFFICER / UNION breakdown
        $fieldToken = $this->createToken([
            'preferred_username' => 'field_chalna',
            'email' => 'field.chalna@modmr.gov.bd',
            'roles' => ['ROLE_FIELD_ENUMERATOR'],
            'administrative_profile' => [
                'tier_level' => 'UNION',
                'scope_id' => $chalnaUnion->id,
                'ancestry_path' => $chalnaUnion->ancestry_path,
            ],
        ]);
        $this->withHeader('Authorization', "Bearer {$fieldToken}")
            ->getJson('/api/v1/reports/central-dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.role_profile.persona', 'FIELD_OFFICER')
            ->assertJsonPath('data.kpis.total_households', 0);
    }

    public function test_cascading_geographical_and_status_filters_and_ai_nl_query_with_audit_logs(): void
    {
        $khulnaDivision = AdministrativeUnit::where('tier_level', 'DIVISION')->where('code', '40')->firstOrFail();
        $barishalDivision = AdministrativeUnit::where('tier_level', 'DIVISION')->where('code', '10')->firstOrFail();

        $ministryToken = $this->createToken();

        // Filter by division_id (Khulna), beneficiary_status=APPROVED, relief_status=DISPATCHED, project_status=ONGOING
        $filteredRes = $this->withHeader('Authorization', "Bearer {$ministryToken}")
            ->getJson('/api/v1/reports/central-dashboard?' . http_build_query([
                'division_id' => $khulnaDivision->id,
                'beneficiary_status' => 'APPROVED',
                'relief_status' => 'DISPATCHED',
                'project_status' => 'ONGOING',
            ]));

        $filteredRes->assertStatus(200)
            ->assertJsonPath('data.kpis.total_households', 1)
            ->assertJsonPath('data.kpis.approved_households', 1)
            ->assertJsonPath('data.kpis.ongoing_projects', 1);

        // Beneficiary status filter DRAFT returns 0 in Khulna division
        $draftRes = $this->withHeader('Authorization', "Bearer {$ministryToken}")
            ->getJson('/api/v1/reports/central-dashboard?' . http_build_query([
                'division_id' => $khulnaDivision->id,
                'beneficiary_status' => 'DRAFT',
            ]));
        $draftRes->assertStatus(200)
            ->assertJsonPath('data.kpis.total_households', 0);

        // District officer attempting to pass out-of-scope division_id is blocked (403)
        $khulnaDrroToken = $this->createToken([
            'preferred_username' => 'drro_scope_guard',
            'email' => 'drro.guard@modmr.gov.bd',
            'roles' => ['ROLE_DRRO'],
            'administrative_profile' => [
                'tier_level' => 'DISTRICT',
                'scope_id' => $this->khulnaDistrict->id,
                'ancestry_path' => $this->khulnaDistrict->ancestry_path,
            ],
        ]);
        $this->withHeader('Authorization', "Bearer {$khulnaDrroToken}")
            ->getJson('/api/v1/reports/central-dashboard?division_id=' . $barishalDivision->id)
            ->assertStatus(403);

        // Realtime telemetry endpoint
        $this->withHeader('Authorization', "Bearer {$ministryToken}")
            ->getJson('/api/v1/reports/realtime')
            ->assertStatus(200)
            ->assertJsonPath('data.database_status', 'CONNECTED');

        // Natural Language AI Query endpoint masks NID patterns, cites sources, and writes AuditLog
        $aiRes = $this->withHeader('Authorization', "Bearer {$ministryToken}")
            ->postJson('/api/v1/reports/ai-query', [
                'query' => 'Show active disasters and warehouse stock for 1990123456789',
            ]);

        $aiRes->assertStatus(200)
            ->assertJsonPath('data.advisory_status', 'DRAFT_ADVISORY')
            ->assertJsonPath('data.requires_human_authorization', true);
        $this->assertStringContainsString('[MASKED_ID]', $aiRes->json('data.query'));
        $this->assertNotEmpty($aiRes->json('data.data_sources'));
        $this->assertTrue(AuditLog::where('action_name', 'AI_ANALYTICS_QUERY')->exists());

        // Reporting lookups must return valid Project::LIFECYCLE_STATUSES
        $this->withHeader('Authorization', "Bearer {$ministryToken}")
            ->getJson('/api/v1/reports/lookups')
            ->assertStatus(200)
            ->assertJsonPath('data.project_statuses.0', 'PROPOSED');

        // Export audit logs endpoint accessible to authorized exporter, blocked for field enumerator
        $this->withHeader('Authorization', "Bearer {$ministryToken}")
            ->postJson('/api/v1/reports/exports', [
                'report_type' => 'EXECUTIVE_SUMMARY',
                'format' => 'CSV',
            ])->assertStatus(201);

        $auditRes = $this->withHeader('Authorization', "Bearer {$ministryToken}")
            ->getJson('/api/v1/reports/exports/audit-logs');
        $auditRes->assertStatus(200);
        $actions = collect($auditRes->json('data'))->pluck('action_name')->all();
        $this->assertContains('REPORT_EXPORT_REQUESTED', $actions);
        $this->assertContains('REPORT_EXPORT_COMPLETED', $actions);

        $fieldToken = $this->createToken([
            'preferred_username' => 'field_no_export',
            'email' => 'field.noexport@modmr.gov.bd',
            'roles' => ['ROLE_FIELD_ENUMERATOR'],
            'administrative_profile' => [
                'tier_level' => 'UPAZILA',
                'scope_id' => $this->dacopeUpazila->id,
                'ancestry_path' => $this->dacopeUpazila->ancestry_path,
            ],
        ]);
        $this->withHeader('Authorization', "Bearer {$fieldToken}")
            ->getJson('/api/v1/reports/exports/audit-logs')
            ->assertStatus(403);
    }
}
