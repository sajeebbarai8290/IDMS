<?php

namespace App\Modules\Gis\Models;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class BoundaryImportHistory extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'gis.boundary_import_histories';

    public function getTable(): string
    {
        return DB::getDriverName() === 'pgsql'
            ? 'gis.boundary_import_histories'
            : 'gis_boundary_import_histories';
    }

    protected $fillable = [
        'spatial_dataset_source_id',
        'administrative_unit_id',
        'previous_version',
        'new_version',
        'previous_crs',
        'new_crs',
        'action_type',
        'topology_valid',
        'overlap_detected',
        'notes',
        'imported_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'topology_valid' => 'boolean',
            'overlap_detected' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function datasetSource(): BelongsTo
    {
        return $this->belongsTo(SpatialDatasetSource::class, 'spatial_dataset_source_id');
    }

    public function administrativeUnit(): BelongsTo
    {
        return $this->belongsTo(AdministrativeUnit::class, 'administrative_unit_id');
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }
}
