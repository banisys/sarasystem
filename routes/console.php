<?php

use App\Workflow\WorkflowEngine;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('workflows:notify-overdue', function (WorkflowEngine $engine): void {
    $engine->notifyOverdueSteps();
})->purpose('Notify workflow follow-up recipients of overdue steps');

Schedule::command('workflows:notify-overdue')->everyMinute()->withoutOverlapping();
