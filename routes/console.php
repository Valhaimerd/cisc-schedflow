<?php

use App\Scheduling\AcademicHorizon;
use App\Scheduling\StandardClassCards;
use App\Scheduling\Tuki\Attachments;
use App\Scheduling\Tuki\IntakeJobs;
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

Artisan::command('tuki:prune-attachments', function (Attachments $attachments) {
    $this->info('Expired attachments removed: '.$attachments->purge());
})->purpose('Remove expired private Tuki uploads');

if (config('tuki.enabled')) {
    Schedule::command('tuki:prune-attachments')->hourly();
}

Artisan::command('tuki:work-intake {--once : Process at most one job and exit}', function (IntakeJobs $jobs, Attachments $attachments) {
    if (! config('tuki.enabled') || ! config('scheduling.enabled')) {
        return 0;
    }

    $nextPrune = 0;
    do {
        if ($nextPrune <= time()) {
            $jobs->prune();
            $attachments->purge();
            $nextPrune = time() + 3600;
        }
        $worked = $jobs->workOnce();
        if ($this->option('once')) {
            return 0;
        }
        if (! $worked) {
            sleep(2);
        }
    } while (true);
})->purpose('Process private Tuki attachment reviews');
