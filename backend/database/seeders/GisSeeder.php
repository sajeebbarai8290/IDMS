<?php

namespace Database\Seeders;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\User;
use App\Modules\Disaster\Models\DisasterEvent;
use App\Modules\Gis\Models\Geofence;
use App\Modules\Gis\Models\SpatialDatasetSource;
use App\Modules\Gis\Models\SpatialFeature;
use App\Modules\Gis\Models\SpatialLayer;
use App\Modules\Gis\Services\PostGisGeometryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class GisSeeder extends Seeder
{
    public function run(): void
    {
        $adminUser = User::where('role_code', 'ROLE_SUPER_ADMIN')->first() ?? User::first();
        $postgis = app(PostGisGeometryService::class);

        // 1. Documented Official Administrative Boundary Dataset Provenance (NO invented polygons)
        SpatialDatasetSource::updateOrCreate(
            ['dataset_code' => 'BBS_HDX_BGD_ADM_4326'],
            [
                'id' => Str::uuid()->toString(),
                'title_en' => 'Bangladesh Official Administrative Boundaries (ADM1-ADM4 BBS GeoCode Registry)',
                'title_bn' => 'বাংলাদেশ সরকারি প্রশাসনিক সীমানা (বিভাগ-জেলা-উপজেলা-ইউনিয়ন বিবিএস জিওকোড)',
                'publisher' => 'Bangladesh Bureau of Statistics (BBS) / LGED / HDX COD-AB',
                'version' => '2024-COD-AB-v4',
                'publication_date' => '2024-03-15',
                'crs' => 'EPSG:4326',
                'license' => 'Creative Commons Attribution for Intergovernmental Organisations (CC BY-IGO)',
                'source_url' => 'https://data.humdata.org/dataset/cod-ab-bgd',
                'tier_coverage' => 'DIVISION,DISTRICT,UPAZILA,UNION',
                'features_imported' => 0,
                'validation_status' => 'AWAITING_OFFICIAL_DATASET',
                'notes' => 'Official administrative polygons must be imported via `php artisan gis:import-boundaries` or POST /api/v1/gis/boundaries/import using verified BBS/LGED GeoJSON/Shapefile datasets. Synthetic boundary polygons are never generated.',
                'imported_by' => $adminUser?->id,
                'imported_at' => now(),
            ]
        );

        // 2. Register GeoServer WMS/WFS + Protected Laravel API Layer Catalog
        $layers = [
            [
                'layer_code' => 'admin_boundaries',
                'geoserver_workspace' => 'idms',
                'geoserver_layer_name' => 'idms:administrative_units',
                'title_en' => 'Administrative Boundaries (Division–Union)',
                'title_bn' => 'প্রশাসনিক সীমানা (বিভাগ–ইউনিয়ন)',
                'geometry_type' => 'MULTIPOLYGON',
                'service_mode' => 'HYBRID',
                'access_level' => 'SCOPED',
                'required_permission' => 'gis.map.view',
                'default_color' => '#334155',
                'supports_clustering' => false,
                'supports_heatmap' => false,
                'is_geoserver_published' => true,
                'sort_order' => 10,
                'style_config' => ['strokeWidth' => 1.5, 'fillOpacity' => 0.08],
            ],
            [
                'layer_code' => 'disasters',
                'geoserver_workspace' => 'idms',
                'geoserver_layer_name' => 'idms:disaster_events',
                'title_en' => 'Active & Historical Disaster Locations',
                'title_bn' => 'সক্রিয় ও ঐতিহাসিক দুর্যোগ অবস্থান',
                'geometry_type' => 'POINT',
                'service_mode' => 'HYBRID',
                'access_level' => 'SCOPED',
                'required_permission' => 'disaster.event.view',
                'default_color' => '#dc2626',
                'supports_clustering' => true,
                'supports_heatmap' => true,
                'is_geoserver_published' => true,
                'sort_order' => 20,
                'style_config' => ['radius' => 8, 'clusterDistance' => 45],
            ],
            [
                'layer_code' => 'affected_zones',
                'geoserver_workspace' => 'idms',
                'geoserver_layer_name' => 'idms:affected_zones',
                'title_en' => 'Affected Geographic Hazard Zones',
                'title_bn' => 'ক্ষতিগ্রস্ত ভৌগোলিক ও ঝুঁকিপূর্ণ এলাকা',
                'geometry_type' => 'POLYGON',
                'service_mode' => 'HYBRID',
                'access_level' => 'SCOPED',
                'required_permission' => 'disaster.event.view',
                'default_color' => '#ea580c',
                'supports_clustering' => false,
                'supports_heatmap' => false,
                'is_geoserver_published' => true,
                'sort_order' => 30,
                'style_config' => ['fillOpacity' => 0.25, 'strokeWidth' => 2],
            ],
            [
                'layer_code' => 'warehouses',
                'geoserver_workspace' => 'idms',
                'geoserver_layer_name' => 'idms:warehouses',
                'title_en' => 'Relief Warehouses & Storage Hubs',
                'title_bn' => 'ত্রাণ গুদাম ও মজুদ কেন্দ্র',
                'geometry_type' => 'POINT',
                'service_mode' => 'HYBRID',
                'access_level' => 'SCOPED',
                'required_permission' => 'warehouse.facility.view',
                'default_color' => '#0284c7',
                'supports_clustering' => true,
                'supports_heatmap' => false,
                'is_geoserver_published' => true,
                'sort_order' => 40,
                'style_config' => ['radius' => 7],
            ],
            [
                'layer_code' => 'distribution_points',
                'geoserver_workspace' => 'idms',
                'geoserver_layer_name' => 'idms:distribution_points',
                'title_en' => 'Relief Distribution Points',
                'title_bn' => 'ত্রাণ বিতরণ কেন্দ্র',
                'geometry_type' => 'POINT',
                'service_mode' => 'HYBRID',
                'access_level' => 'SCOPED',
                'required_permission' => 'relief.allocation.view',
                'default_color' => '#16a34a',
                'supports_clustering' => true,
                'supports_heatmap' => false,
                'is_geoserver_published' => true,
                'sort_order' => 50,
                'style_config' => ['radius' => 7],
            ],
            [
                'layer_code' => 'damage_assessments',
                'geoserver_workspace' => 'idms',
                'geoserver_layer_name' => 'idms:damage_assessments',
                'title_en' => 'Damage Assessment Hotspots',
                'title_bn' => 'ক্ষয়ক্ষতি নিরূপণ হটস্পট',
                'geometry_type' => 'POINT',
                'service_mode' => 'HYBRID',
                'access_level' => 'SCOPED',
                'required_permission' => 'damage.assessment.view',
                'default_color' => '#9333ea',
                'supports_clustering' => true,
                'supports_heatmap' => true,
                'is_geoserver_published' => true,
                'sort_order' => 60,
                'style_config' => ['radius' => 6],
            ],
            [
                'layer_code' => 'beneficiaries',
                'geoserver_workspace' => 'idms',
                'geoserver_layer_name' => null,
                'title_en' => 'Protected Beneficiary Locations (PII-Shielded)',
                'title_bn' => 'সুরক্ষিত উপকারভোগী অবস্থান (ব্যক্তিগত তথ্য গোপন)',
                'geometry_type' => 'POINT',
                'service_mode' => 'API_GEOJSON',
                'access_level' => 'PROTECTED_PII',
                'required_permission' => 'gis.beneficiary_layer.view',
                'default_color' => '#0f766e',
                'supports_clustering' => true,
                'supports_heatmap' => true,
                'is_geoserver_published' => false,
                'sort_order' => 70,
                'style_config' => ['neverPublishToOpenWfs' => true, 'externalPartnerAggregated' => true],
            ],
            [
                'layer_code' => 'spatial_features',
                'geoserver_workspace' => 'idms',
                'geoserver_layer_name' => 'idms:spatial_features',
                'title_en' => 'Geo-Tagged Features (Points, Corridors & Zones)',
                'title_bn' => 'জিও-ট্যাগকৃত উপাদান (বিন্দু, রুট ও এলাকা)',
                'geometry_type' => 'MIXED',
                'service_mode' => 'HYBRID',
                'access_level' => 'SCOPED',
                'required_permission' => 'gis.map.view',
                'default_color' => '#d97706',
                'supports_clustering' => true,
                'supports_heatmap' => false,
                'is_geoserver_published' => true,
                'sort_order' => 80,
                'style_config' => ['supportsDraw' => true],
            ],
            [
                'layer_code' => 'geofences',
                'geoserver_workspace' => 'idms',
                'geoserver_layer_name' => 'idms:geofences',
                'title_en' => 'Active Geo-Fences & Safety Perimeters',
                'title_bn' => 'সক্রিয় জিও-ফেন্স ও নিরাপত্তা সীমানা',
                'geometry_type' => 'POLYGON',
                'service_mode' => 'HYBRID',
                'access_level' => 'SCOPED',
                'required_permission' => 'gis.map.view',
                'default_color' => '#b91c1c',
                'supports_clustering' => false,
                'supports_heatmap' => false,
                'is_geoserver_published' => true,
                'sort_order' => 90,
                'style_config' => ['lineDash' => [6, 4], 'fillOpacity' => 0.14],
            ],
            [
                'layer_code' => 'response_centers',
                'geoserver_workspace' => 'idms',
                'geoserver_layer_name' => 'idms:response_centers',
                'title_en' => 'Emergency Response Centers & Operations',
                'title_bn' => 'জরুরি সাড়াদান কেন্দ্র ও কার্যক্রম',
                'geometry_type' => 'POINT',
                'service_mode' => 'HYBRID',
                'access_level' => 'SCOPED',
                'required_permission' => 'response.operation.view',
                'default_color' => '#7c3aed',
                'supports_clustering' => true,
                'supports_heatmap' => false,
                'is_geoserver_published' => true,
                'sort_order' => 55,
                'style_config' => ['radius' => 7],
            ],
        ];

        foreach ($layers as $layer) {
            SpatialLayer::updateOrCreate(
                ['layer_code' => $layer['layer_code']],
                $layer
            );
        }

        // 3. Seed representative Point, LineString, and Polygon spatial features + Geo-fence
        $dacopeUpz = AdministrativeUnit::where('name_en', 'Dacope')->first()
            ?? AdministrativeUnit::where('tier_level', 'UPAZILA')->first();
        $cycloneEvent = DisasterEvent::first();

        if ($dacopeUpz && SpatialFeature::count() === 0) {
            $routeGeoJson = [
                'type' => 'LineString',
                'coordinates' => [
                    [89.5105, 22.5720],
                    [89.5280, 22.5595],
                    [89.5460, 22.5410],
                ],
            ];
            $route = SpatialFeature::create([
                'feature_code' => 'GIS-FEAT-ROUTE-001',
                'feature_category' => 'EVACUATION_ROUTE',
                'geometry_type' => 'LINESTRING',
                'title_en' => 'Dacope Primary Cyclone Shelter Evacuation Corridor',
                'title_bn' => 'দাকোপ প্রধান ঘূর্ণিঝড় আশ্রয়কেন্দ্র সরিয়ে নেওয়া রুট',
                'description' => 'All-weather evacuation corridor linking union feeder roads to elevated shelters.',
                'administrative_unit_id' => $dacopeUpz->id,
                'disaster_event_id' => $cycloneEvent?->id,
                'latitude' => 22.5595,
                'longitude' => 89.5280,
                'geometry_geojson' => $routeGeoJson,
                'length_km' => $postgis->calculateLineLengthKm($routeGeoJson),
                'severity_level' => 'HIGH',
                'status' => 'ACTIVE',
                'properties' => ['surface' => 'paved', 'verified_by_ddm' => true],
                'created_by' => $adminUser?->id,
                'updated_by' => $adminUser?->id,
            ]);
            $postgis->syncSpatialFeatureGeometry($route);

            $stagingPolygon = [
                'type' => 'Polygon',
                'coordinates' => [[
                    [89.5050, 22.5820],
                    [89.5240, 22.5820],
                    [89.5240, 22.5670],
                    [89.5050, 22.5670],
                    [89.5050, 22.5820],
                ]],
            ];
            $zone = SpatialFeature::create([
                'feature_code' => 'GIS-FEAT-ZONE-001',
                'feature_category' => 'HAZARD_ZONE',
                'geometry_type' => 'POLYGON',
                'title_en' => 'Sutarkhali Tidal Surge Embankment Sector',
                'title_bn' => 'সুতারখালী জোয়ার-জলোচ্ছ্বাস বাঁধ খাত',
                'description' => 'Low-lying tidal surge monitoring sector along Sibsa river embankment.',
                'administrative_unit_id' => $dacopeUpz->id,
                'disaster_event_id' => $cycloneEvent?->id,
                'latitude' => 22.5745,
                'longitude' => 89.5145,
                'geometry_geojson' => $stagingPolygon,
                'area_sq_km' => $postgis->calculatePolygonAreaSqKm($stagingPolygon),
                'severity_level' => 'CRITICAL',
                'status' => 'ACTIVE',
                'properties' => ['polder' => 'Polder-32'],
                'created_by' => $adminUser?->id,
                'updated_by' => $adminUser?->id,
            ]);
            $postgis->syncSpatialFeatureGeometry($zone);
        }

        if ($dacopeUpz && Geofence::count() === 0) {
            $fenceGeoJson = [
                'type' => 'Polygon',
                'coordinates' => [[
                    [89.5000, 22.5900],
                    [89.5550, 22.5900],
                    [89.5550, 22.5350],
                    [89.5000, 22.5350],
                    [89.5000, 22.5900],
                ]],
            ];
            $fence = Geofence::create([
                'fence_code' => 'GF-DACOPE-001',
                'name_en' => 'Dacope Coastal High-Risk Evacuation Perimeter',
                'name_bn' => 'দাকোপ উপকূলীয় উচ্চ-ঝুঁকিপূর্ণ সরিয়ে নেওয়া জিও-ফেন্স',
                'fence_type' => 'EVACUATION_MANDATORY',
                'geometry_type' => 'POLYGON',
                'administrative_unit_id' => $dacopeUpz->id,
                'disaster_event_id' => $cycloneEvent?->id,
                'center_lat' => 22.5625,
                'center_lng' => 89.5275,
                'radius_meters' => null,
                'geometry_geojson' => $fenceGeoJson,
                'area_sq_km' => $postgis->calculatePolygonAreaSqKm($fenceGeoJson),
                'severity_level' => 'CRITICAL',
                'alert_on_entry' => true,
                'alert_on_exit' => true,
                'is_active' => true,
                'description' => 'Mandatory coastal perimeter monitored during cyclone warning phase.',
                'created_by' => $adminUser?->id,
                'updated_by' => $adminUser?->id,
            ]);
            $postgis->syncGeofenceGeometry($fence);
        }
    }
}
