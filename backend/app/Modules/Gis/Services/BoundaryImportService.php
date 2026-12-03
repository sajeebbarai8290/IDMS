<?php

namespace App\Modules\Gis\Services;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\AuditLog;
use App\Core\Models\User;
use App\Modules\Gis\Models\BoundaryImportHistory;
use App\Modules\Gis\Models\SpatialDatasetSource;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Official Bangladesh Administrative Boundary Importer.
 *
 * Imports verified GeoJSON polygon/multipolygon boundaries matched strictly to existing
 * official BBS GeoCode administrative units (Division, District, Upazila, Union).
 * Validates topology (ST_IsValid / ring checks) & sibling overlaps and preserves full version history.
 */
class BoundaryImportService
{
    public function __construct(
        protected PostGisGeometryService $geometryService
    ) {
    }

    /**
     * Import an official GeoJSON FeatureCollection of administrative boundaries.
     *
     * @param  array<string, mixed>  $featureCollection
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public function importFeatureCollection(array $featureCollection, array $metadata, ?User $actor = null): array
    {
        if (($featureCollection['type'] ?? null) !== 'FeatureCollection' || !is_array($featureCollection['features'] ?? null)) {
            throw new InvalidArgumentException('Input payload must be a valid GeoJSON FeatureCollection.');
        }

        $publisher = trim((string) ($metadata['publisher'] ?? 'Bangladesh Bureau of Statistics (BBS)'));
        $version = trim((string) ($metadata['version'] ?? '2024'));
        $publicationDate = $metadata['publication_date'] ?? null;
        $crs = strtoupper(trim((string) ($metadata['crs'] ?? 'EPSG:4326')));
        $license = trim((string) ($metadata['license'] ?? 'CC BY-IGO / Government Open Data'));
        $datasetCode = trim((string) ($metadata['dataset_code'] ?? ('ADMIN-BND-' . strtoupper(Str::random(6)))));
        $allowOverlaps = (bool) ($metadata['allow_overlaps'] ?? false);

        $matchedCount = 0;
        $validCount = 0;
        $invalidCount = 0;
        $overlapCount = 0;
        $unmatchedCodes = [];
        $validationErrors = [];
        $updatedUnits = [];

        DB::transaction(function () use (
            $featureCollection,
            $metadata,
            $publisher,
            $version,
            $publicationDate,
            $crs,
            $license,
            $datasetCode,
            $allowOverlaps,
            $actor,
            &$matchedCount,
            &$validCount,
            &$invalidCount,
            &$overlapCount,
            &$unmatchedCodes,
            &$validationErrors,
            &$updatedUnits
        ) {
            $source = SpatialDatasetSource::updateOrCreate(
                ['dataset_code' => $datasetCode],
                [
                    'title_en' => $metadata['title_en'] ?? 'Official Bangladesh Administrative Boundaries',
                    'title_bn' => $metadata['title_bn'] ?? 'বাংলাদেশ সরকারি প্রশাসনিক সীমানা',
                    'publisher' => $publisher,
                    'version' => $version,
                    'publication_date' => $publicationDate,
                    'crs' => $crs,
                    'license' => $license,
                    'source_url' => $metadata['source_url'] ?? null,
                    'tier_coverage' => $metadata['tier_coverage'] ?? 'DIVISION,DISTRICT,UPAZILA,UNION',
                    'notes' => $metadata['notes'] ?? null,
                    'imported_by' => $actor?->id,
                    'imported_at' => now(),
                ]
            );

            foreach ($featureCollection['features'] as $idx => $feature) {
                if (!is_array($feature) || empty($feature['geometry'])) {
                    continue;
                }

                $props = $feature['properties'] ?? [];
                $identifier = (string) ($props['bbs_code'] ?? $props['code'] ?? $props['ADM4_PCODE'] ?? $props['ADM3_PCODE'] ?? $props['ADM2_PCODE'] ?? $props['ADM1_PCODE'] ?? $props['name_en'] ?? "index-{$idx}");

                $geom = $this->geometryService->normalizeGeometry($feature['geometry']);
                if (!in_array($geom['type'], ['Polygon', 'MultiPolygon'], true)) {
                    throw new InvalidArgumentException('Administrative boundaries must contain Polygon or MultiPolygon geometries.');
                }

                // Topology validation (ST_IsValid / self-intersection)
                $topology = $this->geometryService->validatePolygonTopology($geom);
                if (!$topology['valid']) {
                    $invalidCount++;
                    $validationErrors[] = [
                        'identifier' => $identifier,
                        'error' => 'TOPOLOGY_INVALID',
                        'detail' => $topology['reason'],
                    ];
                    continue;
                }

                $unit = $this->resolveAdminUnit($props);
                if (!$unit) {
                    $unmatchedCodes[] = $identifier;
                    continue;
                }

                // Overlap check against same-tier administrative siblings
                $overlapCheck = $this->geometryService->detectSiblingPolygonOverlap($unit, $geom);
                if ($overlapCheck['overlaps'] && !$allowOverlaps) {
                    $overlapCount++;
                    $validationErrors[] = [
                        'identifier' => $identifier,
                        'error' => 'SIBLING_OVERLAP_DETECTED',
                        'detail' => 'Polygon interior overlaps with administrative unit(s): ' . implode(', ', $overlapCheck['overlapping_codes']),
                    ];
                    continue;
                }

                $validCount++;
                $hadPreviousBoundary = !empty($unit->boundary_geojson);
                $prevVersion = $unit->boundary_version;
                $prevCrs = $unit->boundary_crs;

                $centroid = $this->geometryService->extractCentroid($geom);
                $unit->update([
                    'boundary_geojson' => $geom,
                    'boundary_source' => $publisher,
                    'boundary_version' => $version,
                    'boundary_crs' => $crs,
                    'boundary_license' => $license,
                    'latitude' => $unit->latitude ?? $centroid['lat'],
                    'longitude' => $unit->longitude ?? $centroid['lng'],
                ]);

                $this->geometryService->syncAdminUnitBoundaryGeometry($unit);

                BoundaryImportHistory::create([
                    'spatial_dataset_source_id' => $source->id,
                    'administrative_unit_id' => $unit->id,
                    'previous_version' => $prevVersion,
                    'new_version' => $version,
                    'previous_crs' => $prevCrs,
                    'new_crs' => $crs,
                    'action_type' => $hadPreviousBoundary ? 'UPDATED' : 'CREATED',
                    'topology_valid' => true,
                    'overlap_detected' => $overlapCheck['overlaps'],
                    'notes' => $metadata['notes'] ?? null,
                    'imported_by' => $actor?->id,
                    'created_at' => now(),
                ]);

                $matchedCount++;
                $updatedUnits[] = [
                    'id' => $unit->id,
                    'code' => $unit->code,
                    'name_en' => $unit->name_en,
                    'tier_level' => $unit->tier_level,
                    'action_type' => $hadPreviousBoundary ? 'UPDATED' : 'CREATED',
                ];
            }

            $source->update([
                'features_imported' => $matchedCount,
                'validation_status' => ($invalidCount > 0 || $overlapCount > 0)
                    ? ($matchedCount > 0 ? 'PARTIAL_WITH_WARNINGS' : 'FAILED_VALIDATION')
                    : 'VERIFIED',
                'valid_geometries_count' => $validCount,
                'invalid_geometries_count' => $invalidCount,
                'overlapping_geometries_count' => $overlapCount,
                'validation_errors' => !empty($validationErrors) ? array_slice($validationErrors, 0, 50) : null,
            ]);
        });

        Cache::increment('gis:cache_version');

        AuditLog::log(
            'gis.boundaries.imported',
            AdministrativeUnit::class,
            null,
            null,
            [
                'dataset_code' => $datasetCode,
                'publisher' => $publisher,
                'version' => $version,
                'publication_date' => $publicationDate,
                'crs' => $crs,
                'matched_count' => $matchedCount,
                'invalid_count' => $invalidCount,
                'overlap_count' => $overlapCount,
                'unmatched_count' => count($unmatchedCodes),
            ],
            $actor,
            null,
            ['module' => 'gis', 'severity' => 'WARNING']
        );

        return [
            'dataset_code' => $datasetCode,
            'publisher' => $publisher,
            'version' => $version,
            'publication_date' => $publicationDate,
            'crs' => $crs,
            'license' => $license,
            'matched_count' => $matchedCount,
            'valid_geometries_count' => $validCount,
            'invalid_geometries_count' => $invalidCount,
            'overlapping_geometries_count' => $overlapCount,
            'validation_errors' => array_slice($validationErrors, 0, 25),
            'unmatched_count' => count($unmatchedCodes),
            'unmatched_identifiers' => array_slice($unmatchedCodes, 0, 25),
            'updated_units' => array_slice($updatedUnits, 0, 50),
        ];
    }

    /**
     * Resolve an official administrative unit strictly by BBS code or exact tier + English name.
     */
    protected function resolveAdminUnit(array $props): ?AdministrativeUnit
    {
        $candidateCodes = array_filter([
            $props['administrative_unit_id'] ?? null,
            $props['bbs_code'] ?? null,
            $props['code'] ?? null,
            $props['ADM4_PCODE'] ?? null,
            $props['ADM3_PCODE'] ?? null,
            $props['ADM2_PCODE'] ?? null,
            $props['ADM1_PCODE'] ?? null,
        ]);

        foreach ($candidateCodes as $candidate) {
            $clean = trim((string) $candidate);
            if ($clean === '') {
                continue;
            }
            $byId = Str::isUuid($clean) ? AdministrativeUnit::find($clean) : null;
            if ($byId) {
                return $byId;
            }
            $normalizedBbs = preg_replace('/^BD/i', '', $clean);
            $unit = AdministrativeUnit::where('code', $clean)
                ->orWhere('code', $normalizedBbs)
                ->first();
            if ($unit) {
                return $unit;
            }
        }

        $nameEn = trim((string) ($props['name_en'] ?? $props['ADM4_EN'] ?? $props['ADM3_EN'] ?? $props['ADM2_EN'] ?? $props['ADM1_EN'] ?? ''));
        if ($nameEn === '') {
            return null;
        }

        $tier = strtoupper(trim((string) ($props['tier_level'] ?? '')));
        $query = AdministrativeUnit::whereRaw('LOWER(name_en) = ?', [strtolower($nameEn)]);
        if ($tier !== '') {
            $query->where('tier_level', $tier);
        }

        return $query->first();
    }
}
