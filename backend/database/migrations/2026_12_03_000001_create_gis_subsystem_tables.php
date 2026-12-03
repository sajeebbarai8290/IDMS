<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations for the IDMS GIS Subsystem (PostGIS + GeoServer + OpenLayers).
     * Supports PostgreSQL/PostGIS ('gis' schema) and SQLite (:memory: testing fallback).
     */
    public function up(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        if ($isPgsql) {
            DB::statement('CREATE EXTENSION IF NOT EXISTS postgis;');
            DB::statement('CREATE SCHEMA IF NOT EXISTS gis;');
        }

        $usersTable = $isPgsql ? 'core.users' : 'users';
        $adminUnitsTable = $isPgsql ? 'core.administrative_units' : 'administrative_units';
        $disastersTable = $isPgsql ? 'disaster.disaster_events' : 'disaster_events';
        $distPointsTable = $isPgsql ? 'distribution.distribution_points' : 'distribution_points';
        $distVouchersTable = $isPgsql ? 'distribution.distribution_vouchers' : 'distribution_vouchers';

        $sourcesTable = $isPgsql ? 'gis.spatial_dataset_sources' : 'gis_spatial_dataset_sources';
        $layersTable = $isPgsql ? 'gis.spatial_layers' : 'gis_spatial_layers';
        $featuresTable = $isPgsql ? 'gis.spatial_features' : 'gis_spatial_features';
        $geofencesTable = $isPgsql ? 'gis.geofences' : 'gis_geofences';

        // 1. Extend core.administrative_units with boundary GeoJSON fallback & official dataset provenance
        Schema::table($adminUnitsTable, function (Blueprint $table) {
            $table->json('boundary_geojson')->nullable()->after('longitude');
            $table->string('boundary_source', 150)->nullable()->after('boundary_geojson');
            $table->string('boundary_version', 60)->nullable()->after('boundary_source');
            $table->string('boundary_crs', 40)->default('EPSG:4326')->after('boundary_version');
            $table->string('boundary_license', 120)->nullable()->after('boundary_crs');
        });

        // 2. Ensure distribution points & vouchers have PostGIS geometry columns & GIST indexes
        if ($isPgsql) {
            DB::statement("ALTER TABLE {$distPointsTable} ADD COLUMN IF NOT EXISTS location_geom geometry(Point, 4326) NULL;");
            DB::statement("CREATE INDEX IF NOT EXISTS idx_distribution_points_geom ON {$distPointsTable} USING GIST (location_geom);");
            DB::statement("UPDATE {$distPointsTable} SET location_geom = ST_SetSRID(ST_MakePoint(longitude::double precision, latitude::double precision), 4326) WHERE location_geom IS NULL AND latitude IS NOT NULL AND longitude IS NOT NULL;");

            DB::statement("ALTER TABLE {$distVouchersTable} ADD COLUMN IF NOT EXISTS location_geom geometry(Point, 4326) NULL;");
            DB::statement("CREATE INDEX IF NOT EXISTS idx_distribution_vouchers_geom ON {$distVouchersTable} USING GIST (location_geom);");
            DB::statement("UPDATE {$distVouchersTable} SET location_geom = ST_SetSRID(ST_MakePoint(distribution_lng::double precision, distribution_lat::double precision), 4326) WHERE location_geom IS NULL AND distribution_lat IS NOT NULL AND distribution_lng IS NOT NULL;");
        }

        // 3. Official Geographic Dataset Provenance Catalog
        Schema::create($sourcesTable, function (Blueprint $table) use ($usersTable) {
            $table->uuid('id')->primary();
            $table->string('dataset_code', 60)->unique();
            $table->string('title_en', 180);
            $table->string('title_bn', 220)->nullable();
            $table->string('publisher', 180);
            $table->string('version', 60);
            $table->string('crs', 40)->default('EPSG:4326');
            $table->string('license', 160);
            $table->string('source_url', 500)->nullable();
            $table->string('tier_coverage', 120)->default('DIVISION,DISTRICT,UPAZILA,UNION');
            $table->integer('features_imported')->default(0);
            $table->text('notes')->nullable();
            $table->uuid('imported_by')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();

            $table->foreign('imported_by')->references('id')->on($usersTable)->onDelete('set null');
        });

        // 4. Registered GIS Layer Catalog (GeoServer WMS/WFS + Protected Laravel API layers)
        Schema::create($layersTable, function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('layer_code', 60)->unique();
            $table->string('geoserver_workspace', 60)->default('idms');
            $table->string('geoserver_layer_name', 120)->nullable();
            $table->string('title_en', 150);
            $table->string('title_bn', 200);
            $table->string('geometry_type', 30)->index()->comment('POINT, LINESTRING, POLYGON, MULTIPOLYGON, MIXED');
            $table->string('service_mode', 30)->default('HYBRID')->comment('API_GEOJSON, GEOSERVER_WMS, GEOSERVER_WFS, HYBRID');
            $table->string('access_level', 30)->default('SCOPED')->index()->comment('PUBLIC_OPEN, SCOPED, PROTECTED_PII, RESTRICTED_ADMIN');
            $table->string('required_permission', 100)->nullable();
            $table->string('default_color', 20)->default('#0d6efd');
            $table->boolean('supports_clustering')->default(false);
            $table->boolean('supports_heatmap')->default(false);
            $table->boolean('is_geoserver_published')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(100);
            $table->json('style_config')->nullable();
            $table->timestamps();
        });

        // 5. Geo-tagged Spatial Features (Point, LineString, Polygon, MultiPolygon)
        Schema::create($featuresTable, function (Blueprint $table) use ($adminUnitsTable, $disastersTable, $usersTable) {
            $table->uuid('id')->primary();
            $table->string('feature_code', 50)->unique();
            $table->string('feature_category', 50)->index()
                ->comment('GEO_TAG, EVACUATION_ROUTE, EMBANKMENT_LINE, AFFECTED_ROAD, CYCLONE_TRACK, HAZARD_ZONE, RELIEF_CORRIDOR, CUSTOM');
            $table->string('geometry_type', 30)->index()->comment('POINT, LINESTRING, POLYGON, MULTIPOLYGON, MULTILINESTRING');
            $table->string('title_en', 180);
            $table->string('title_bn', 220)->nullable();
            $table->text('description')->nullable();
            $table->uuid('administrative_unit_id')->nullable()->index();
            $table->uuid('disaster_event_id')->nullable()->index();
            $table->string('entity_type', 80)->nullable();
            $table->uuid('entity_id')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->json('geometry_geojson');
            $table->decimal('area_sq_km', 14, 4)->nullable();
            $table->decimal('length_km', 14, 4)->nullable();
            $table->string('severity_level', 30)->default('MODERATE')->index();
            $table->string('status', 30)->default('ACTIVE')->index();
            $table->json('properties')->nullable();
            $table->uuid('created_by')->nullable()->index();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('administrative_unit_id')->references('id')->on($adminUnitsTable)->onDelete('restrict');
            $table->foreign('disaster_event_id')->references('id')->on($disastersTable)->onDelete('set null');
            $table->foreign('created_by')->references('id')->on($usersTable)->onDelete('set null');
            $table->foreign('updated_by')->references('id')->on($usersTable)->onDelete('set null');
        });

        if ($isPgsql) {
            DB::statement("ALTER TABLE {$featuresTable} ADD COLUMN geom geometry(Geometry, 4326) NULL;");
            DB::statement("CREATE INDEX idx_gis_spatial_features_geom ON {$featuresTable} USING GIST (geom);");
        }

        // 6. Geo-Fencing Perimeters (Polygon / MultiPolygon / Buffered Point)
        Schema::create($geofencesTable, function (Blueprint $table) use ($adminUnitsTable, $disastersTable, $usersTable) {
            $table->uuid('id')->primary();
            $table->string('fence_code', 50)->unique();
            $table->string('name_en', 180);
            $table->string('name_bn', 220)->nullable();
            $table->string('fence_type', 40)->index()
                ->comment('HAZARD_EXCLUSION, EVACUATION_MANDATORY, RELIEF_SERVICE_AREA, WAREHOUSE_BUFFER, DISTRIBUTION_PERIMETER');
            $table->string('geometry_type', 30)->default('POLYGON');
            $table->uuid('administrative_unit_id')->nullable()->index();
            $table->uuid('disaster_event_id')->nullable()->index();
            $table->decimal('center_lat', 10, 7)->nullable();
            $table->decimal('center_lng', 10, 7)->nullable();
            $table->integer('radius_meters')->nullable();
            $table->json('geometry_geojson')->nullable();
            $table->decimal('area_sq_km', 14, 4)->nullable();
            $table->string('severity_level', 30)->default('WARNING')->index();
            $table->boolean('alert_on_entry')->default(true);
            $table->boolean('alert_on_exit')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->text('description')->nullable();
            $table->uuid('created_by')->nullable()->index();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('administrative_unit_id')->references('id')->on($adminUnitsTable)->onDelete('restrict');
            $table->foreign('disaster_event_id')->references('id')->on($disastersTable)->onDelete('set null');
            $table->foreign('created_by')->references('id')->on($usersTable)->onDelete('set null');
            $table->foreign('updated_by')->references('id')->on($usersTable)->onDelete('set null');
        });

        if ($isPgsql) {
            DB::statement("ALTER TABLE {$geofencesTable} ADD COLUMN fence_geom geometry(Geometry, 4326) NULL;");
            DB::statement("CREATE INDEX idx_gis_geofences_geom ON {$geofencesTable} USING GIST (fence_geom);");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';
        $adminUnitsTable = $isPgsql ? 'core.administrative_units' : 'administrative_units';

        Schema::dropIfExists($isPgsql ? 'gis.geofences' : 'gis_geofences');
        Schema::dropIfExists($isPgsql ? 'gis.spatial_features' : 'gis_spatial_features');
        Schema::dropIfExists($isPgsql ? 'gis.spatial_layers' : 'gis_spatial_layers');
        Schema::dropIfExists($isPgsql ? 'gis.spatial_dataset_sources' : 'gis_spatial_dataset_sources');

        Schema::table($adminUnitsTable, function (Blueprint $table) {
            $table->dropColumn([
                'boundary_geojson',
                'boundary_source',
                'boundary_version',
                'boundary_crs',
                'boundary_license',
            ]);
        });
    }
};
