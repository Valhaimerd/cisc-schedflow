<?php

use App\Scheduling\AcademicHorizon;
use App\Scheduling\StandardClassCards;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('schedule:ensure-terms', function (AcademicHorizon $horizon, StandardClassCards $standard) {
    $horizon->ensureThrough(now());
    $standard->provisionOpenTerms();
    $this->info('Academic terms are ready.');
})->purpose('Ensure the registrar planning horizon exists');

if (config('scheduling.enabled')) {
    Schedule::command('schedule:ensure-terms')->daily()->timezone(AcademicHorizon::TIMEZONE);
}
