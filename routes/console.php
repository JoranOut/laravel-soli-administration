<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sync:google-contacts --sync')->daily();
Schedule::command('sync:instruments')->hourly();
Schedule::command('sync:sad-members')->daily();
Schedule::command('roles:sync-derived')->daily();
Schedule::command('passport:purge')->daily();
Schedule::command('activitylog:clean --force')->daily();

// Shared hosting has no supervisor: the scheduler runs updates and drains the queue.
Schedule::command('app:update --pending')->everyMinute()->withoutOverlapping(60)->runInBackground();
Schedule::command('queue:work --stop-when-empty --max-time=55')->everyMinute()->withoutOverlapping()->runInBackground()
    ->when(fn () => (bool) config('updates.root'));
