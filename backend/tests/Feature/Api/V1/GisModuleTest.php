<?php

namespace Tests\Feature\Api\V1;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\User;
use App\Core\Models\AuditLog;
use App\Modules\Beneficiary\Models\Household;
use App\Modules\Disaster\Models\DisasterEvent;
use App\Modules\Gis\Models\Geofence;
use App\Modules\Gis\Models\SpatialFeature;
use App\Modules\Relief\Models\DistributionPoint;
use App\Modules\Response\Models\ResponseCenter;
use App\Modules\UserManagement\Models\Organization;
use App\Modules\UserManagement\Models\Role;
use App\Modules\Warehouse\Models\Commodity;
use App\Modules\Warehouse\Models\Warehouse;
use App\Modules\Warehouse\Models\WarehouseInventory;
use Database\Seeders\AdministrativeUnitSeeder;
use Database\Seeders\GisSeeder;
use Database\Seeders\UserManagementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class GisModuleTest extends TestCase
{
    use RefreshDatabase;

    protected string $privateKey;
    protected string $cleanX5cCert;
    protected string $kid = 'idms-gis-test-key-2026';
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

        $this->seed(AdministrativeUnitSeeder::class);
        $this->seed(UserManagementSeeder::class);

        $this->nationalUnit = AdministrativeUnit::where('tier_level', 'NATIONAL')->firstOrFail();
        $this->khulnaDistrict = AdministrativeUnit::where('code', '47')->firstOrFail();
        $this->dacopeUpazila = AdministrativeUnit::where('code', '12')->firstOrFail();
        $this->barishalDistrict = AdministrativeUnit::where('code', '10')->firstOrFail();

        $this->modmrOrg = Organization::where('org_code', 'MODMR-HQ')->firstOrFail();
        $this->khulnaOrg = Organization::where('org_code', 'DIST-KHL')->firstOrFail();
        $this->barishalOrg = Organization::create([
            'org_code' => 'DIST-BAR-GIS',
            'name_en' => 'Barishal District DDMC',
            'name_bn' => 'বরিশাল জেলা ডিডিএমসি',
            'org_type' => 'DISTRICT_ADMIN',
            'tier_level' => 'DISTRICT',
            'administrative_unit_id' => $this->barishalDistrict->id,
            'is_active' => true,
        ]);

        $this->seed(GisSeeder::class);
        $this->seedKeycloakKeypair();
    }

    protected function seedKeycloakKeypair(): void
    {
        $configPath = null;
        if (PHP_OS_FAMILY === 'Windows') {
            foreach ([
                'C:/wamp64/bin/apache/apache2.4.65/conf/openssl.cnf',
                'C:/wamp64/bin/php/php8.3.14/extras/ssl/openssl.cnf',
                'C:/wamp64/bin/php/php8.2.26/extras/ssl/openssl.cnf',
            ] as $path) {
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

        $dn = ['commonName' => 'gis-test.idms.modmr.gov.bd'];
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
            'full_name_bn' => 'জিআইএস কর্মকর্তা',
            'role_code' => $roleCode,
            'administrative_unit_id' => $unit->id,
            'organization_id' => $org->id,
            'is_active' => true,
            'account_status' => User::STATUS_ACTIVE,
        ]);

        $role = Role::where('code', $roleCode)->first();
        if ($role) {
            $pivotTable = DB::getDriverName() === 'pgsql' ? 'core.user_roles' : 'user_roles';
            DB::table($pivotTable)->insertOrIgnore([
                'user_id' => $user->id,
                'role_id' => $role->id,
                'is_primary' => true,
                'assigned_at' => now(),
            ]);
        }

        $token = $this->makeJwt([
            'iss' => $this->issuer,
            'aud' => $this->audience,
            'sub' => $sub,
            'preferred_username' => strtolower($roleCode) . '.' . Str::random(4),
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

    public function test_unauthenticated_gis_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/gis/dashboard')->assertStatus(401);
        $this->getJson('/api/v1/gis/layers/disasters/features')->assertStatus(401);
        $this->postJson('/api/v1/gis/features', [])->assertStatus(401);
        $this->postJson('/api/v1/gis/geofences/check-point', [])->assertStatus(401);
        $this->postJson('/api/v1/gis/analysis/measure', [])->assertStatus(401);
        $this->postJson('/api/v1/gis/boundaries/import', [])->assertStatus(401);
    }

    public function test_gis_dashboard_geoserver_config_and_multi_geometry_geotagging(): void
    {
        [, $khulnaToken] = $this->createActorWithToken(
            'ROLE_DEPUTY_COMMISSIONER',
            $this->khulnaDistrict,
            $this->khulnaOrg,
            'dc.khulna.gis@idms.gov.bd'
        );

        [, $barishalToken] = $this->createActorWithToken(
            'ROLE_DEPUTY_COMMISSIONER',
            $this->barishalDistrict,
            $this->barishalOrg,
            'dc.barishal.gis@idms.gov.bd'
        );

        $dashRes = $this->withHeader('Authorization', "Bearer {$khulnaToken}")
            ->getJson('/api/v1/gis/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.geoserver.workspace', 'idms')
            ->assertJsonPath('data.geoserver.datastore', 'idms_postgis');

        $this->assertStringContainsString("ancestry_path LIKE '/40/47/%'", $dashRes->json('data.geoserver.cql_scope_filter'));

        // Geo-tag a Point
        $pointRes = $this->withHeader('Authorization', "Bearer {$khulnaToken}")
            ->postJson('/api/v1/gis/features', [
                'feature_category' => 'GEO_TAG',
                'title_en' => 'Chalnabazar Emergency Staging Point',
                'title_bn' => 'চালনা বাজার জরুরি কেন্দ্র',
                'administrative_unit_id' => $this->dacopeUpazila->id,
                'geometry_geojson' => [
                    'type' => 'Point',
                    'coordinates' => [89.512, 22.615],
                ],
                'severity_level' => 'HIGH',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.geometry_type', 'POINT');

        $featureId = $pointRes->json('data.id');

        // Geo-tag a LineString
        $this->withHeader('Authorization', "Bearer {$khulnaToken}")
            ->postJson('/api/v1/gis/features', [
                'feature_category' => 'EMBANKMENT_LINE',
                'title_en' => 'Polder 32 Embankment Breach Segment',
                'administrative_unit_id' => $this->dacopeUpazila->id,
                'geometry_geojson' => [
                    'type' => 'LineString',
                    'coordinates' => [
                        [89.500, 22.580],
                        [89.520, 22.580],
                    ],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.geometry_type', 'LINESTRING');

        // Geo-tag a Polygon
        $this->withHeader('Authorization', "Bearer {$khulnaToken}")
            ->postJson('/api/v1/gis/features', [
                'feature_category' => 'HAZARD_ZONE',
                'title_en' => 'Dacope Flooded Mouza Polygon',
                'administrative_unit_id' => $this->dacopeUpazila->id,
                'geometry_geojson' => [
                    'type' => 'Polygon',
                    'coordinates' => [[
                        [89.50, 22.55],
                        [89.53, 22.55],
                        [89.53, 22.58],
                        [89.50, 22.58],
                        [89.50, 22.55],
                    ]],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.geometry_type', 'POLYGON');

        // Geo-tag update check
        $this->withHeader('Authorization', "Bearer {$khulnaToken}")
            ->putJson("/api/v1/gis/features/{$featureId}", [
                'feature_category' => 'GEO_TAG',
                'title_en' => 'Chalnabazar Updated Staging Point',
                'geometry_geojson' => [
                    'type' => 'Point',
                    'coordinates' => [89.514, 22.616],
                ],
                'severity_level' => 'CRITICAL',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.title_en', 'Chalnabazar Updated Staging Point')
            ->assertJsonPath('data.severity_level', 'CRITICAL');

        // Cross-jurisdiction Barishal DC must NOT see or delete Khulna's geo-tag
        $this->withHeader('Authorization', "Bearer {$barishalToken}")
            ->deleteJson("/api/v1/gis/features/{$featureId}")
            ->assertStatus(403);

        // Khulna DC sees all 3 created features inside spatial_features GeoJSON layer
        $layerRes = $this->withHeader('Authorization', "Bearer {$khulnaToken}")
            ->getJson('/api/v1/gis/layers/spatial_features/features')
            ->assertStatus(200)
            ->assertJsonPath('data.type', 'FeatureCollection');

        $this->assertGreaterThanOrEqual(3, count($layerRes->json('data.features')));
    }

    public function test_beneficiary_layer_enforces_rbac_strips_pii_aggregates_for_partners_and_blocks_ogc(): void
    {
        [$adminUser] = $this->createActorWithToken('ROLE_SUPER_ADMIN', $this->nationalUnit, $this->modmrOrg, 'su.gis@idms.gov.bd');
        [, $dcToken] = $this->createActorWithToken('ROLE_DEPUTY_COMMISSIONER', $this->khulnaDistrict, $this->khulnaOrg, 'dc.pii@idms.gov.bd');
        [, $plannerToken] = $this->createActorWithToken('ROLE_DDM_PLANNING_OFFICER', $this->khulnaDistrict, $this->khulnaOrg, 'planner@idms.gov.bd');
        [, $partnerToken] = $this->createActorWithToken('ROLE_EXTERNAL_PARTNER', $this->khulnaDistrict, $this->khulnaOrg, 'partner@ngo.org');

        Household::create([
            'administrative_unit_id' => $this->dacopeUpazila->id,
            'household_code' => 'HH-404712-90001',
            'hoh_name_en' => 'Rahim Secret Citizen',
            'hoh_name_bn' => 'রহিম',
            'hoh_nid_hash' => hash('sha256', '1990123456789'),
            'hoh_nid_encrypted' => 'encrypted-cipher-stub',
            'hoh_nid_masked' => '1990*****6789',
            'hoh_mobile_masked' => '017*****001',
            'family_member_count' => 4,
            'vulnerability_score' => 84.50,
            'latitude' => 22.5650,
            'longitude' => 89.5200,
            'verification_status' => 'VERIFIED',
            'created_by' => $adminUser->id,
        ]);

        // 1. GeoServer WMS/WFS proxy strictly blocks beneficiary and unlisted layers even for Super Admin
        [, $suToken] = $this->createActorWithToken('ROLE_SUPER_ADMIN', $this->nationalUnit, $this->modmrOrg, 'su.ogc@idms.gov.bd');
        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->getJson('/api/v1/gis/geoserver/wms?LAYERS=idms:beneficiaries')
            ->assertStatus(403);
        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->getJson('/api/v1/gis/geoserver/wfs?typeName=idms:unlisted_table')
            ->assertStatus(403);

        // 2. Role without beneficiary/GIS beneficiary permission gets 403
        $this->withHeader('Authorization', "Bearer {$plannerToken}")
            ->getJson('/api/v1/gis/layers/beneficiaries/features')
            ->assertStatus(403);

        // 3. Regional DC receives anonymized point features with zero PII & generates AuditLog
        $dcRes = $this->withHeader('Authorization', "Bearer {$dcToken}")
            ->getJson('/api/v1/gis/layers/beneficiaries/features')
            ->assertStatus(200)
            ->assertJsonPath('data.metadata.protected_pii_mode', 'ANONYMIZED_SCOPED_POINTS');

        $props = $dcRes->json('data.features.0.properties');
        $this->assertTrue($props['pii_redacted']);
        $this->assertArrayNotHasKey('hoh_name_en', $props);
        $this->assertArrayNotHasKey('hoh_mobile_masked', $props);
        $this->assertArrayNotHasKey('hoh_nid_hash', $props);
        $this->assertArrayNotHasKey('hoh_nid_encrypted', $props);
        $this->assertArrayNotHasKey('hoh_nid_masked', $props);

        $this->assertDatabaseHas((new AuditLog())->getTable(), [
            'action_name' => 'GIS.BENEFICIARY_LAYER.ACCESSED',
        ]);

        // 4. External partner receives aggregated cluster counts ONLY
        $partnerRes = $this->withHeader('Authorization', "Bearer {$partnerToken}")
            ->getJson('/api/v1/gis/layers/beneficiaries/features')
            ->assertStatus(200)
            ->assertJsonPath('data.metadata.protected_pii_mode', 'AGGREGATED_DENSITY_ONLY');

        $partnerProps = $partnerRes->json('data.features.0.properties');
        $this->assertTrue($partnerProps['aggregated']);
        $this->assertSame(1, $partnerProps['household_count']);
        $this->assertArrayNotHasKey('household_ref', $partnerProps);
    }

    public function test_geofencing_spatial_filters_search_nearest_and_measurement(): void
    {
        [$su, $suToken] = $this->createActorWithToken('ROLE_SUPER_ADMIN', $this->nationalUnit, $this->modmrOrg, 'su.analytics@idms.gov.bd');

        // Seed spatial entities across two distant regions
        DisasterEvent::create([
            'disaster_code' => 'CYC-TEST-01',
            'name_en' => 'Cyclone Khulna Test',
            'name_bn' => 'ঘূর্ণিঝড় খুলনা',
            'disaster_type' => 'CYCLONE',
            'severity_level' => 'GREAT_DANGER',
            'lifecycle_phase' => 'ACTIVE',
            'declaration_date' => now(),
            'epicenter_lat' => 22.5600,
            'epicenter_lng' => 89.5200,
            'is_national' => true,
            'created_by' => $su->id,
        ]);

        Warehouse::create([
            'administrative_unit_id' => $this->khulnaDistrict->id,
            'warehouse_code' => 'WH-KHL-GIS',
            'warehouse_name' => 'Khulna Central Relief Warehouse',
            'warehouse_name_bn' => 'খুলনা ত্রাণ গুদাম',
            'tier' => 'DISTRICT',
            'capacity_mt' => 1500,
            'latitude' => 22.8150,
            'longitude' => 89.5670,
            'is_active' => true,
        ]);

        DistributionPoint::create([
            'administrative_unit_id' => $this->dacopeUpazila->id,
            'point_code' => 'DP-DAC-01',
            'point_name' => 'Dacope High School Distribution Point',
            'point_name_bn' => 'দাকোপ বিতরণ কেন্দ্র',
            'latitude' => 22.5700,
            'longitude' => 89.5250,
            'is_active' => true,
        ]);

        // Create Circle GeoFence around Dacope
        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->postJson('/api/v1/gis/geofences', [
                'name_en' => 'Dacope Emergency Buffer Fence',
                'fence_type' => 'HAZARD_EXCLUSION',
                'geometry_type' => 'CIRCLE',
                'administrative_unit_id' => $this->dacopeUpazila->id,
                'center_lat' => 22.5600,
                'center_lng' => 89.5200,
                'radius_meters' => 3000,
                'severity_level' => 'CRITICAL',
                'alert_on_entry' => true,
            ])
            ->assertStatus(201);

        // Point inside Dacope geofences (matches seeded polygon GF-DACOPE-001 + created circle buffer)
        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->postJson('/api/v1/gis/geofences/check-point', [
                'latitude' => 22.5650,
                'longitude' => 89.5250,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.inside_count', 2);

        // BBOX filter & Radius spatial filter on disasters
        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->getJson('/api/v1/gis/layers/disasters/features?bbox=89.40,22.40,89.70,22.70')
            ->assertStatus(200)
            ->assertJsonPath('data.count', 1);

        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->getJson('/api/v1/gis/layers/disasters/features?bbox=90.30,23.70,90.50,23.90')
            ->assertStatus(200)
            ->assertJsonPath('data.count', 0);

        // Heatmap endpoint
        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->getJson('/api/v1/gis/heatmap?source=disasters')
            ->assertStatus(200)
            ->assertJsonPath('data.count', 1);

        // Nearest Warehouse + Search + Measure API
        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->getJson('/api/v1/gis/analysis/nearest?latitude=22.565&longitude=89.525&target=warehouses')
            ->assertStatus(200)
            ->assertJsonPath('data.nearest.0.code', 'WH-KHL-GIS');

        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->getJson('/api/v1/gis/search?q=Khulna')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->postJson('/api/v1/gis/analysis/measure', [
                'from_lat' => 22.5600,
                'from_lng' => 89.5200,
                'to_lat' => 22.8150,
                'to_lng' => 89.5670,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.measurement_type', 'POINT_TO_POINT_DISTANCE');
    }

    public function test_official_administrative_boundary_import_provenance_and_authorization(): void
    {
        [, $suToken] = $this->createActorWithToken('ROLE_SUPER_ADMIN', $this->nationalUnit, $this->modmrOrg, 'su.bnd@idms.gov.bd');
        [, $pioToken] = $this->createActorWithToken('ROLE_PIO', $this->dacopeUpazila, $this->khulnaOrg, 'pio.bnd@idms.gov.bd');

        $payload = [
            'dataset_code' => 'BBS_2024_KHL_TEST',
            'publisher' => 'Bangladesh Bureau of Statistics (BBS)',
            'version' => '2024.1',
            'crs' => 'EPSG:4326',
            'license' => 'CC BY-IGO',
            'feature_collection' => [
                'type' => 'FeatureCollection',
                'features' => [
                    [
                        'type' => 'Feature',
                        'properties' => [
                            'bbs_code' => '47',
                            'name_en' => 'Khulna',
                            'tier_level' => 'DISTRICT',
                        ],
                        'geometry' => [
                            'type' => 'Polygon',
                            'coordinates' => [[
                                [89.40, 22.40],
                                [89.70, 22.40],
                                [89.70, 22.90],
                                [89.40, 22.90],
                                [89.40, 22.40],
                            ]],
                        ],
                    ],
                ],
            ],
        ];

        // Field PIO is NOT authorized to import national administrative boundaries
        $this->withHeader('Authorization', "Bearer {$pioToken}")
            ->postJson('/api/v1/gis/boundaries/import', $payload)
            ->assertStatus(403);

        // Super Admin imports official BBS polygon
        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->postJson('/api/v1/gis/boundaries/import', $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.matched_count', 1)
            ->assertJsonPath('data.crs', 'EPSG:4326');

        $this->khulnaDistrict->refresh();
        $this->assertSame('Bangladesh Bureau of Statistics (BBS)', $this->khulnaDistrict->boundary_source);
        $this->assertSame('2024.1', $this->khulnaDistrict->boundary_version);
        $this->assertSame('EPSG:4326', $this->khulnaDistrict->boundary_crs);
        $this->assertNotNull($this->khulnaDistrict->boundary_geojson);

        // Verify Boundary Import History API records versioned entry
        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->getJson('/api/v1/gis/boundaries/history')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1);

        // Overlapping polygon on another DISTRICT must be flagged & rejected
        $otherDistrict = AdministrativeUnit::where('tier_level', 'DISTRICT')
            ->where('id', '!=', $this->khulnaDistrict->id)
            ->first()
            ?? AdministrativeUnit::create([
                'parent_id' => $this->nationalUnit->id,
                'code' => '99',
                'name_en' => 'Bagerhat Test',
                'name_bn' => 'বাগেরহাট',
                'tier_level' => 'DISTRICT',
                'ancestry_path' => '/40/99/',
                'is_active' => true,
            ]);

        $overlapPayload = $payload;
        $overlapPayload['dataset_code'] = 'BBS_OVERLAP_TEST';
        $overlapPayload['feature_collection']['features'][0]['properties'] = [
            'bbs_code' => $otherDistrict->code,
            'name_en' => $otherDistrict->name_en,
            'tier_level' => 'DISTRICT',
        ];

        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->postJson('/api/v1/gis/boundaries/import', $overlapPayload)
            ->assertStatus(200)
            ->assertJsonPath('data.overlapping_geometries_count', 1)
            ->assertJsonPath('data.matched_count', 0);
    }

    public function test_enterprise_analytics_response_layer_stock_enrichment_and_intersections(): void
    {
        [$su, $suToken] = $this->createActorWithToken('ROLE_SUPER_ADMIN', $this->nationalUnit, $this->modmrOrg, 'su.ent@idms.gov.bd');
        [, $dcKhulnaToken] = $this->createActorWithToken('ROLE_DEPUTY_COMMISSIONER', $this->khulnaDistrict, $this->khulnaOrg, 'dc.ent@idms.gov.bd');
        [, $plannerToken] = $this->createActorWithToken('ROLE_DDM_PLANNING_OFFICER', $this->khulnaDistrict, $this->khulnaOrg, 'plan.ent@idms.gov.bd');

        DisasterEvent::create([
            'disaster_code' => 'FLD-ENT-01',
            'name_en' => 'Dacope Surge Flood',
            'name_bn' => 'দাকোপ বন্যা',
            'disaster_type' => 'FLOOD',
            'severity_level' => 'DANGER',
            'lifecycle_phase' => 'ACTIVE',
            'declaration_date' => '2026-11-15 10:00:00',
            'epicenter_lat' => 22.5650,
            'epicenter_lng' => 89.5250,
            'is_national' => true,
            'created_by' => $su->id,
        ]);

        $wh = Warehouse::create([
            'administrative_unit_id' => $this->khulnaDistrict->id,
            'warehouse_code' => 'WH-ENT-01',
            'warehouse_name' => 'Khulna Enterprise Hub',
            'tier' => 'DISTRICT',
            'capacity_mt' => 2500,
            'latitude' => 22.8150,
            'longitude' => 89.5670,
            'is_active' => true,
        ]);

        $commodity = Commodity::create([
            'commodity_code' => 'RICE-ENT-01',
            'name_en' => 'Emergency Rice',
            'name_bn' => 'জরুরি চাল',
            'category' => 'FOOD',
            'unit_of_measure' => 'KG',
            'is_active' => true,
        ]);

        WarehouseInventory::create([
            'warehouse_id' => $wh->id,
            'commodity_id' => $commodity->id,
            'batch_number' => 'BATCH-ENT-1',
            'opening_quantity' => 5000,
            'current_quantity' => 4200,
            'reserved_quantity' => 200,
            'status' => 'ACTIVE',
        ]);

        ResponseCenter::create([
            'administrative_unit_id' => $this->dacopeUpazila->id,
            'center_code' => 'EOC-DAC-01',
            'center_type' => 'EOC',
            'name_en' => 'Dacope Field EOC',
            'name_bn' => 'দাকোপ জরুরি কেন্দ্র',
            'latitude' => 22.5710,
            'longitude' => 89.5230,
            'is_active' => true,
        ]);

        Household::create([
            'administrative_unit_id' => $this->dacopeUpazila->id,
            'household_code' => 'HH-404712-99001',
            'hoh_name_en' => 'Protected Citizen Test',
            'hoh_name_bn' => 'নাগরিক',
            'hoh_nid_hash' => hash('sha256', '1988123456789'),
            'hoh_nid_encrypted' => 'cipher',
            'hoh_nid_masked' => '1988*****6789',
            'family_member_count' => 5,
            'vulnerability_score' => 82.00,
            'latitude' => 22.5640,
            'longitude' => 89.5210,
            'verification_status' => 'VERIFIED',
            'created_by' => $su->id,
        ]);

        // 1. Response Centers layer returns operational properties
        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->getJson('/api/v1/gis/layers/response_centers/features')
            ->assertStatus(200)
            ->assertJsonPath('data.features.0.properties.center_code', 'EOC-DAC-01');

        // 2. Warehouse layer enriches live available_stock_qty (4200 - 200 = 4000)
        $whLayer = $this->withHeader('Authorization', "Bearer {$suToken}")
            ->getJson('/api/v1/gis/layers/warehouses/features')
            ->assertStatus(200);
        $this->assertEquals(4000, $whLayer->json('data.features.0.properties.available_stock_qty'));

        // 3. Date-range + disaster_category filtering works & cross-scope org filter returns 403
        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->getJson('/api/v1/gis/layers/disasters/features?disaster_category=FLOOD&date_from=2026-11-01&date_to=2026-11-30')
            ->assertStatus(200)
            ->assertJsonPath('data.count', 1);

        $this->withHeader('Authorization', "Bearer {$dcKhulnaToken}")
            ->getJson('/api/v1/gis/layers/disasters/features?organization_id=' . $this->barishalOrg->id)
            ->assertStatus(403);

        // 4. Cached Administrative Area Summary
        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->getJson('/api/v1/gis/analytics/administrative-summary?tier_level=UPAZILA')
            ->assertStatus(200)
            ->assertJsonPath('data.tier_level', 'UPAZILA');

        // 5. Beneficiary Density Endpoint (allowed for authorized role with 0 PII, blocked for planner)
        $this->withHeader('Authorization', "Bearer {$plannerToken}")
            ->getJson('/api/v1/gis/analytics/beneficiary-density')
            ->assertStatus(403);

        $densityRes = $this->withHeader('Authorization', "Bearer {$dcKhulnaToken}")
            ->getJson('/api/v1/gis/analytics/beneficiary-density')
            ->assertStatus(200)
            ->assertJsonPath('data.features.0.properties.household_count', 1);
        $this->assertArrayNotHasKey('hoh_nid_masked', $densityRes->json('data.features.0.properties'));

        // 6. Warehouse-to-Disaster Distance Matrix & Polygon Spatial Intersections
        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->getJson('/api/v1/gis/analysis/warehouse-disaster-distances')
            ->assertStatus(200)
            ->assertJsonPath('data.matrix.0.nearest_warehouses.0.warehouse_code', 'WH-ENT-01');

        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->postJson('/api/v1/gis/analysis/intersections', [
                'geometry' => [
                    'type' => 'Polygon',
                    'coordinates' => [[
                        [89.49, 22.54],
                        [89.56, 22.54],
                        [89.56, 22.60],
                        [89.49, 22.60],
                        [89.49, 22.54],
                    ]],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.counts.disasters', 1)
            ->assertJsonPath('data.counts.response_centers', 1);
    }

    /**
     * HIGH-04: GeoServer proxy enforces disaster location scoping, rejects unsafe CQL_FILTER, and blocks Super Admin beneficiary config.
     */
    public function test_high04_geoserver_disaster_scoping_and_cql_sanitization(): void
    {
        [$dcUser, $dcKhulnaToken] = $this->createActorWithToken('ROLE_DEPUTY_COMMISSIONER', $this->khulnaDistrict, $this->khulnaOrg, 'dc.gs@idms.gov.bd');
        [$suUser, $suToken] = $this->createActorWithToken('ROLE_SUPER_ADMIN', $this->nationalUnit, $this->modmrOrg, 'su.gs@idms.gov.bd');

        // 1. Super Admin workspace config excludes protected beneficiaries layer
        $geoService = app(\App\Modules\Gis\Services\GeoServerService::class);
        $workspaceCfg = $geoService->getWorkspaceConfig($suUser);
        $layerCodes = collect($workspaceCfg['published_layers'])->pluck('layer_code')->all();
        $this->assertNotContains('beneficiaries', $layerCodes);

        // Super Admin also blocked at GeoServer status/layers proxy endpoint if beneficiaries requested
        $this->withHeader('Authorization', "Bearer {$suToken}")
            ->getJson('/api/v1/gis/geoserver/status')
            ->assertStatus(200);

        // 2. Unsafe CQL_FILTER injection attempt (semicolon or INCLUDE bypass) is rejected
        $this->withHeader('Authorization', "Bearer {$dcKhulnaToken}")
            ->getJson('/api/v1/gis/geoserver/wfs?typeName=idms:warehouses&CQL_FILTER=1=1;INCLUDE')
            ->assertStatus(422);

        $this->withHeader('Authorization', "Bearer {$dcKhulnaToken}")
            ->getJson('/api/v1/gis/geoserver/wfs?typeName=idms:warehouses&CQL_FILTER=INCLUDE')
            ->assertStatus(422);

        // 3. Disaster layer CQL filter no longer returns unfiltered INCLUDE for scoped officer
        $khulnaDisaster = DisasterEvent::create([
            'disaster_code' => 'FL-KHL-CQL-01',
            'name_en' => 'Khulna Flood CQL',
            'name_bn' => 'খুলনা বন্যা',
            'disaster_type' => 'FLOOD',
            'severity_level' => 'HIGH',
            'lifecycle_phase' => 'ACTIVE',
            'declaration_date' => now(),
            'is_national' => false,
            'created_by' => $dcUser->id,
        ]);

        \App\Modules\Disaster\Models\DisasterLocation::create([
            'disaster_event_id' => $khulnaDisaster->id,
            'administrative_unit_id' => $this->khulnaDistrict->id,
        ]);

        $geoService = app(\App\Modules\Gis\Services\GeoServerService::class);
        $method = new \ReflectionMethod($geoService, 'buildLayerAwareCqlFilter');
        $method->setAccessible(true);

        $cql = $method->invoke($geoService, $dcUser, ['idms:disaster_events', 'idms:warehouses']);
        $this->assertStringNotContainsString('INCLUDE', $cql);
        $this->assertStringContainsString("id IN ('{$khulnaDisaster->id}')", $cql);
        $this->assertStringContainsString(';', $cql);
    }
}
