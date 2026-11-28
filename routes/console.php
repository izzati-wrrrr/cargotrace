<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Kurs diperbarui otomatis tiap hari. Di server dijalankan oleh cron (schedule:run).
Schedule::command('rates:refresh')->dailyAt('02:00')->withoutOverlapping();