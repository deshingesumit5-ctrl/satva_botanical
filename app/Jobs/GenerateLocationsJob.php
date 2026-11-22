<?php

namespace App\Jobs;

use App\Models\LocationGenerationLog;
use App\Services\BulkLocationGenerationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateLocationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;
    public int $tries = 1;

    public function __construct(public int $generationLogId)
    {
    }

    public function handle(BulkLocationGenerationService $service): void
    {
        $log = LocationGenerationLog::find($this->generationLogId);
        if (!$log) {
            return;
        }
        $service->executeGeneration($log);
    }
}
