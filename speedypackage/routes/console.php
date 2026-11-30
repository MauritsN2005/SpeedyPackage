<?php

use App\Services\Pakketten\ParcelNotifications;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('speedypackage:volgmails', function (ParcelNotifications $notifications): int {
    DB::table('parcel_details')->whereNull('notification_sent_at')
        ->chunkById(50, function ($batch) use ($notifications): void {
            foreach ($batch as $parcel) {
                $notifications->attempt($parcel->parcel_id);
            }
        }, 'parcel_id');

    return 0;
})->purpose('Verstuur openstaande Track & Trace-mails opnieuw');

Schedule::command('speedypackage:volgmails')->everyFiveMinutes()->withoutOverlapping(10);
