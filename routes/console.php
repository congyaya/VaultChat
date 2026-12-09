<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily retention purge: queued so the worker performs the deletions. Runs at
// 02:15 local time when traffic is lowest.
Schedule::command('vaultchat:retention-purge')
    ->dailyAt('02:15')
    ->withoutOverlapping();

// Presence sweep every five minutes keeps derived presence reporting fresh.
Schedule::command('vaultchat:presence-sweep')
    ->everyFiveMinutes()
    ->withoutOverlapping();
