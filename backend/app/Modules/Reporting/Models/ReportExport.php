<?php

namespace App\Modules\Reporting\Models;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\User;
use App\Core\Traits\HasJurisdictionScope;
use App\Modules\UserManagement\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ReportExport extends Model
{
    use HasUuids, SoftDeletes, HasJurisdictionScope;

    public const FORMAT_PDF = 'PDF';
    public const FORMAT_XLSX = 'XLSX';
    public const FORMAT_CSV = 'CSV';
    public const FORMAT_DOCX = 'DOCX';

    public const FORMATS = [
        self::FORMAT_PDF,
        self::FORMAT_XLSX,
        self::FORMAT_CSV,
        self::FORMAT_DOCX,
    ];

    public const STATUS_PENDING = 'PENDING';
    public const STATUS_PROCESSING = 'PROCESSING';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_FAILED = 'FAILED';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PROCESSING,
        self::STATUS_COMPLETED,
        self::STATUS_FAILED,
    ];

    protected $table = 'analytics.report_exports';

    public function getTable(): string
    {
        return $this->getConnection()->getDriverName() === 'pgsql'
            ? 'analytics.report_exports'
            : 'report_exports';
    }

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'export_no',
        'report_configuration_id',
        'report_type',
        'format',
        'title_en',
        'title_bn',
        'filters',
        'selected_columns',
        'status',
        'is_async',
        'total_rows',
        'storage_disk',
        'file_path',
        'file_name',
        'mime_type',
        'file_size_bytes',
        'sha256_hash',
        'data_sources',
        'completeness_warnings',
        'methodology_notes',
        'error_message',
        'administrative_unit_id',
        'organization_id',
        'requested_by',
        'generated_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'selected_columns' => 'array',
            'is_async' => 'boolean',
            'total_rows' => 'integer',
            'file_size_bytes' => 'integer',
            'data_sources' => 'array',
            'completeness_warnings' => 'array',
            'generated_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function configuration(): BelongsTo
    {
        return $this->belongsTo(ReportConfiguration::class, 'report_configuration_id');
    }

    public function administrativeUnit(): BelongsTo
    {
        return $this->belongsTo(AdministrativeUnit::class, 'administrative_unit_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
