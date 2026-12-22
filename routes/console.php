<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('users:purge-trashed-users')->daily();
Schedule::command('events:purge-trashed-events')->daily();
Schedule::command('orders:expire')->everyMinute()->withoutOverlapping();

Artisan::command('logs:clear', function () {
    array_map('unlink', array_filter((array) glob(storage_path('logs/*.log'))));
    $this->comment('Logs have been cleared!');
})->describe('Clear log files');
