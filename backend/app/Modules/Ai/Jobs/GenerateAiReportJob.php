<?php

namespace App\Modules\Ai\Jobs;

use App\Core\Models\User;
use App\Modules\Ai\Models\AiGeneratedReport;
use App\Modules\Ai\Services\AiReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateAiReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [15, 60, 180];

    public function __construct(
        public readonly string $reportId,
        public readonly string $actorId
    ) {}

    public function handle(AiReportService $reportService): void
    {
        $report = AiGeneratedReport::find($this->reportId);
        $actor = User::find($this->actorId);

        if (!$report || !$actor) {
            return;
        }

        $reportService->populateReport($report, $actor);
    }
}
