<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\AutomaticTimerService;
use App\Services\LocaleService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AutomaticTimerTick implements ShouldQueue
{
    use Queueable;

    /**
     * Execute the job.
     */
    public function handle(AutomaticTimerService $automaticTimer): void
    {
        new LocaleService;
        $automaticTimer->tick();
    }
}
