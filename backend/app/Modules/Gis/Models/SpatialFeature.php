<?php

namespace App\Modules\Gis\Models;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\User;
use App\Core\Traits\HasJurisdictionScope;
use App\Modules\Disaster\Models\DisasterEvent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class SpatialFeature extends Model
{
    use HasUuids, SoftDeletes, HasJurisdictionScope;

    protected $table = 'gis.spatial_features';

    public function getTable(): string
    {
        return DB::getDriverName() === 'pgsql'
            ? 'gis.spatial_features'
            : 'gis_spatial_features';
    }

    protected $fillable = [
        'feature_code',
        'feature_category',
        'geometry_type',
        'title_en',
        'title_bn',
        'description',
        'administrative_unit_id',
        'disaster_event_id',
        'entity_type',
        'entity_id',
        'latitude',
        'longitude',
        'geometry_geojson',
        'area_sq_km',
        'length_km',
        'severity_level',
        'status',
        'properties',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'geometry_geojson' => 'array',
            'area_sq_km' => 'float',
            'length_km' => 'float',
            'properties' => 'array',
        ];
    }

    public function administrativeUnit(): BelongsTo
    {
        return $this->belongsTo(AdministrativeUnit::class, 'administrative_unit_id');
    }

    public function disasterEvent(): BelongsTo
    {
        return $this->belongsTo(DisasterEvent::class, 'disaster_event_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function toGeoJsonFeature(): array
    {
        $geometry = $this->geometry_geojson;
        if (empty($geometry) && $this->latitude !== null && $this->longitude !== null) {
            $geometry = [
                'type' => 'Point',
                'coordinates' => [(float) $this->longitude, (float) $this->latitude],
            ];
        }

        return [
            'type' => 'Feature',
            'id' => $this->id,
            'geometry' => $geometry,
            'properties' => [
                'id' => $this->id,
                'feature_code' => $this->feature_code,
                'feature_category' => $this->feature_category,
                'geometry_type' => $this->geometry_type,
                'title_en' => $this->title_en,
                'title_bn' => $this->title_bn,
                'description' => $this->description,
                'administrative_unit_id' => $this->administrative_unit_id,
                'disaster_event_id' => $this->disaster_event_id,
                'entity_type' => $this->entity_type,
                'entity_id' => $this->entity_id,
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
                'area_sq_km' => $this->area_sq_km,
                'length_km' => $this->length_km,
                'severity_level' => $this->severity_level,
                'status' => $this->status,
                'metadata' => $this->properties ?? [],
                'created_at' => $this->created_at?->toIso8601String(),
            ],
        ];
    }
}
