<?php

namespace App\Console\Commands;

use App\Modules\Gis\Services\BoundaryImportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ImportAdminBoundariesCommand extends Command
{
    protected $signature = 'gis:import-boundaries
        {file : Path to official BBS/LGED/HDX GeoJSON FeatureCollection file}
        {--dataset-code=BBS_HDX_BGD_ADM_4326 : Official dataset registry code}
        {--publisher=Bangladesh Bureau of Statistics (BBS) / LGED : Official dataset publisher}
        {--version=2024-COD-AB-v4 : Dataset version}
        {--crs=EPSG:4326 : Coordinate reference system}
        {--license=CC BY-IGO / Government Open Data : Dataset license}';

    protected $description = 'Import official Bangladesh administrative boundary GeoJSON polygons into PostGIS without fabricating geometries.';

    public function handle(BoundaryImportService $importer): int
    {
        $path = (string) $this->argument('file');
        if (!File::exists($path)) {
            $this->error("Boundary file not found: {$path}");
            return self::FAILURE;
        }

        $decoded = json_decode(File::get($path), true);
        if (!is_array($decoded)) {
            $this->error('Failed to parse boundary JSON file.');
            return self::FAILURE;
        }

        $result = $importer->importFeatureCollection($decoded, [
            'dataset_code' => $this->option('dataset-code'),
            'publisher' => $this->option('publisher'),
            'version' => $this->option('version'),
            'crs' => $this->option('crs'),
            'license' => $this->option('license'),
        ]);

        $this->info("Imported {$result['matched_count']} administrative boundaries ({$result['crs']}, {$result['publisher']}).");
        if ($result['unmatched_count'] > 0) {
            $this->warn("Unmatched boundary features: {$result['unmatched_count']}");
        }

        return self::SUCCESS;
    }
}
