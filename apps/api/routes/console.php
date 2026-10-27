<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Local demo heartbeat
|--------------------------------------------------------------------------
| Instant dispatch requires a GPS fix younger than two minutes (#118/#119).
| In a real deployment each professional app pushes presence on its own.
| For the local demo, synthetic providers push a heartbeat every minute so the
| matching flow behaves like a live platform. This runs in local/testing only.
*/
if (app()->environment('local', 'testing')) {
    Schedule::command('homecare:demo-refresh')
        ->everyMinute()
        ->withoutOverlapping()
        ->runInBackground();
}