<?php

use App\Models\RefreshToken;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('tokens:prune-refresh', function () {
    $deleted = RefreshToken::query()
        ->where(function ($query): void {
            $query->whereNotNull('revoked_at')
                ->orWhere('expires_at', '<', now());
        })
        ->delete();

    $this->info("Pruned {$deleted} refresh tokens.");
})->purpose('Delete revoked or expired refresh tokens');

Schedule::command('tokens:prune-refresh')->daily();
