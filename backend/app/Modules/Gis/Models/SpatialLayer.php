<?php

namespace App\Modules\Gis\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class SpatialLayer extends Model
{
    use HasUuids;

    protected $table = 'gis.spatial_layers';

    public function getTable(): string
    {
        return DB::getDriverName() === 'pgsql'
            ? 'gis.spatial_layers'
            : 'gis_spatial_layers';
    }

    protected $fillable = [
        'layer_code',
        'geoserver_workspace',
        'geoserver_layer_name',
        'title_en',
        'title_bn',
        'geometry_type',
        'service_mode',
        'access_level',
        'required_permission',
        'default_color',
        'supports_clustering',
        'supports_heatmap',
        'is_geoserver_published',
        'is_active',
        'sort_order',
        'style_config',
    ];

    protected function casts(): array
    {
        return [
            'supports_clustering' => 'boolean',
            'supports_heatmap' => 'boolean',
            'is_geoserver_published' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'style_config' => 'array',
        ];
    }
}
