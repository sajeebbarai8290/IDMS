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

class Geofence extends Model
{
    use HasUuids, SoftDeletes, HasJurisdictionScope;

    protected $table = 'gis.geofences';

    public function getTable(): string
    {
        return DB::getDriverName() === 'pgsql'
            ? 'gis.geofences'
            : 'gis_geofences';
    }

    protected $fillable = [
        'fence_code',
        'name_en',
        'name_bn',
        'fence_type',
        'geometry_type',
        'administrative_unit_id',
        'disaster_event_id',
        'center_lat',
        'center_lng',
        'radius_meters',
        'geometry_geojson',
        'area_sq_km',
        'severity_level',
        'alert_on_entry',
        'alert_on_exit',
        'is_active',
        'description',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'center_lat' => 'float',
            'center_lng' => 'float',
            'radius_meters' => 'integer',
            'geometry_geojson' => 'array',
            'area_sq_km' => 'float',
            'alert_on_entry' => 'boolean',
            'alert_on_exit' => 'boolean',
            'is_active' => 'boolean',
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
        if (empty($geometry) && $this->center_lat !== null && $this->center_lng !== null) {
            $geometry = [
                'type' => 'Point',
                'coordinates' => [(float) $this->center_lng, (float) $this->center_lat],
            ];
        }

        return [
            'type' => 'Feature',
            'id' => $this->id,
            'geometry' => $geometry,
            'properties' => [
                'id' => $this->id,
                'fence_code' => $this->fence_code,
                'name_en' => $this->name_en,
                'name_bn' => $this->name_bn,
                'fence_type' => $this->fence_type,
                'geometry_type' => $this->geometry_type,
                'administrative_unit_id' => $this->administrative_unit_id,
                'disaster_event_id' => $this->disaster_event_id,
                'center_lat' => $this->center_lat,
                'center_lng' => $this->center_lng,
                'radius_meters' => $this->radius_meters,
                'area_sq_km' => $this->area_sq_km,
                'severity_level' => $this->severity_level,
                'alert_on_entry' => $this->alert_on_entry,
                'alert_on_exit' => $this->alert_on_exit,
                'is_active' => $this->is_active,
                'description' => $this->description,
            ],
        ];
    }
}
