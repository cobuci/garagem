<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    $disk = Storage::disk('local');
    $oldestAllowed = now()->subDays(7)->getTimestamp();

    foreach ($disk->allFiles('agent-reports') as $file) {
        if ($disk->lastModified($file) < $oldestAllowed) {
            $disk->delete($file);
        }
    }
})->daily()->name('agent-report-pdf-cleanup')->withoutOverlapping();
