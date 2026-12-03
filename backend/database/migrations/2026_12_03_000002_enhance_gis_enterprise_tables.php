<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        $sourcesTable = $isPgsql ? 'gis.spatial_dataset_sources' : 'gis_spatial_dataset_sources';
        $historyTable = $isPgsql ? 'gis.boundary_import_histories' : 'gis_boundary_import_histories';
        $adminUnitsTable = $isPgsql ? 'core.administrative_units' : 'administrative_units';
        $usersTable = $isPgsql ? 'core.users' : 'users';

        Schema::table($sourcesTable, function (Blueprint $table) {
            $table->date('publication_date')->nullable()->after('version');
            $table->string('validation_status', 30)->default('VERIFIED')->after('features_imported');
            $table->integer('valid_geometries_count')->default(0)->after('validation_status');
            $table->integer('invalid_geometries_count')->default(0)->after('valid_geometries_count');
            $table->integer('overlapping_geometries_count')->default(0)->after('invalid_geometries_count');
            $table->json('validation_errors')->nullable()->after('overlapping_geometries_count');
        });

        Schema::create($historyTable, function (Blueprint $table) use ($sourcesTable, $adminUnitsTable, $usersTable) {
            $table->uuid('id')->primary();
            $table->uuid('spatial_dataset_source_id')->index();
            $table->uuid('administrative_unit_id')->index();
            $table->string('previous_version', 60)->nullable();
            $table->string('new_version', 60);
            $table->string('previous_crs', 40)->nullable();
            $table->string('new_crs', 40)->default('EPSG:4326');
            $table->string('action_type', 20)->default('UPDATED');
            $table->boolean('topology_valid')->default(true);
            $table->boolean('overlap_detected')->default(false);
            $table->text('notes')->nullable();
            $table->uuid('imported_by')->nullable()->index();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->foreign('spatial_dataset_source_id')->references('id')->on($sourcesTable)->onDelete('cascade');
            $table->foreign('administrative_unit_id')->references('id')->on($adminUnitsTable)->onDelete('cascade');
            $table->foreign('imported_by')->references('id')->on($usersTable)->onDelete('set null');
        });

        if ($isPgsql) {
            DB::statement("CREATE INDEX IF NOT EXISTS idx_admin_units_centroid_gist ON {$adminUnitsTable} USING GIST (centroid_geom);");
        }
    }

    public function down(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';
        $sourcesTable = $isPgsql ? 'gis.spatial_dataset_sources' : 'gis_spatial_dataset_sources';
        $historyTable = $isPgsql ? 'gis.boundary_import_histories' : 'gis_boundary_import_histories';

        Schema::dropIfExists($historyTable);

        Schema::table($sourcesTable, function (Blueprint $table) {
            $table->dropColumn([
                'publication_date',
                'validation_status',
                'valid_geometries_count',
                'invalid_geometries_count',
                'overlapping_geometries_count',
                'validation_errors',
            ]);
        });
    }
};
