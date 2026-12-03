<?php

namespace App\Modules\Reporting\Jobs;

use App\Modules\Reporting\Models\ReportExport;
use App\Modules\Reporting\Services\ReportExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateReportExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 180;

    public function __construct(
        public string $reportExportId
    ) {}

    public function handle(ReportExportService $exportService): void
    {
        $export = ReportExport::find($this->reportExportId);
        if (!$export || $export->status === ReportExport::STATUS_COMPLETED) {
            return;
        }

        $exportService->processExport($export);
    }
}
