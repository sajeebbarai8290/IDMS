<?php

namespace App\Modules\Gis\Models;

use App\Core\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class SpatialDatasetSource extends Model
{
    use HasUuids;

    protected $table = 'gis.spatial_dataset_sources';

    public function getTable(): string
    {
        return DB::getDriverName() === 'pgsql'
            ? 'gis.spatial_dataset_sources'
            : 'gis_spatial_dataset_sources';
    }

    protected $fillable = [
        'dataset_code',
        'title_en',
        'title_bn',
        'publisher',
        'version',
        'publication_date',
        'crs',
        'license',
        'source_url',
        'tier_coverage',
        'features_imported',
        'validation_status',
        'valid_geometries_count',
        'invalid_geometries_count',
        'overlapping_geometries_count',
        'validation_errors',
        'notes',
        'imported_by',
        'imported_at',
    ];

    protected function casts(): array
    {
        return [
            'publication_date' => 'date',
            'features_imported' => 'integer',
            'valid_geometries_count' => 'integer',
            'invalid_geometries_count' => 'integer',
            'overlapping_geometries_count' => 'integer',
            'validation_errors' => 'array',
            'imported_at' => 'datetime',
        ];
    }

    public function historyRecords(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BoundaryImportHistory::class, 'spatial_dataset_source_id');
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }
}
