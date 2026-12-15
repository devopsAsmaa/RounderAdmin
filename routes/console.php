<?php

use App\Modules\Notifications\Services\TechnicianOverstayService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('rounder:about', function () {
    $this->comment('Rounder Laravel API and administration dashboard');
});

Artisan::command('technicians:check-overstays', function (TechnicianOverstayService $service) {
    $count = $service->checkPendingOverstays();
    $this->info("Checked pending technician stays. Triggered alerts: {$count}");
})->purpose('Trigger overstay alerts for technicians staying >30m at a customer location');

// Schedule::command('technicians:check-overstays')->everyFiveMinutes();
Schedule::command('technicians:check-overstays')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/overstay.log'));
