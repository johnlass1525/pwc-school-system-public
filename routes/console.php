<?php

use App\Console\Commands\PruneLoginActivity;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(PruneLoginActivity::class)->dailyAt('02:00')->timezone(config('app.timezone'))->withoutOverlapping();
