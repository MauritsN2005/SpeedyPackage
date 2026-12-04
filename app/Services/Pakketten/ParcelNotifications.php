<?php

/*
 * Deze service stuurt de ontvanger de Track & Trace-mail.
 */

namespace App\Services\Pakketten;

use App\Models\Parcel;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ParcelNotifications
{
    /**
     * Ik zet de verzenddatum pas nadat de mail is verstuurd. Bij een mailstoring kan de geplande taak
     * hem later opnieuw proberen.
     */
    public function attempt(int $parcelId): bool
    {
        try {
            return DB::transaction(function () use ($parcelId): bool {
                $details = DB::table('parcel_details')->where('parcel_id', $parcelId)->lockForUpdate()->first();
                if ($details === null || $details->notification_sent_at !== null) {
                    return true;
                }

                $parcel = Parcel::findOrFail($parcelId);
                $link = route('klant.volgen', ['code' => $parcel->tracking_code]);
                Mail::raw(
                    "Er is een pakket voor je aangemeld bij SpeedyPackage.\n\nTrack & Trace: ".$parcel->displayCode()."\n\nVolg je pakket na inloggen: $link\nVerifieer het e-mailadres waarop je dit bericht hebt ontvangen.",
                    fn (Message $message) => $message->to($parcel->recipient_email)->subject('Volg je pakket bij SpeedyPackage'),
                );

                DB::table('parcel_details')->where('parcel_id', $parcelId)->update(['notification_sent_at' => now()]);

                return true;
            });
        } catch (Throwable $error) {
            Log::warning('Track & Trace-mail blijft gereed voor een nieuwe verzendpoging.', ['parcel_id' => $parcelId, 'exception' => $error::class]);

            return false;
        }
    }
}
