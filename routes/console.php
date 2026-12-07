<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\PersonalAccessToken;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('model:prune')->dailyAt('03:00');

Artisan::command('sanctum:prune-inactive', function () {
    $cutoff = now()->subMinutes(config('sanctum.inactivity_expiration'));

    $deleted = PersonalAccessToken::query()
        ->where(fn ($query) => $query
            ->where('last_used_at', '<', $cutoff)
            ->orWhere(fn ($query) => $query->whereNull('last_used_at')->where('created_at', '<', $cutoff)))
        ->delete();

    $this->info("Pruned {$deleted} inactive tokens.");
})->purpose('Delete personal access tokens unused for longer than sanctum.inactivity_expiration');

Schedule::command('sanctum:prune-inactive')->dailyAt('04:00')->onOneServer();
