<?php

/*
 * Hier herken ik zowel een gescand verzendetiket als een handmatig ingevulde Track & Trace-code.
 */

namespace App\Services\Pakketten;

use App\Models\Parcel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class ParcelScan
{
    /**
     * De QR op het gedrukte etiket krijgt een ondertekende link met de pakketgegevens.
     */
    public function signedUrl(Parcel $parcel): string
    {
        $url = URL::signedRoute('pakket.scan', [
            'versie' => 1,
            'parcel' => $parcel->tracking_code,
            'afz' => $parcel->sender_postcode,
            'ontv' => $parcel->recipient_postcode,
            'rayon' => $parcel->region_code,
        ], absolute: false);

        return rtrim(config('app.url'), '/').$url;
    }

    /**
     * Bij een QR controleer ik of het etiket geldig is. Bij handmatige invoer zoek ik het pakket op via
     * de code.
     *
     * @return array{parcel: Parcel, method: string}
     */
    public function identify(string $value): array
    {
        $value = trim($value);
        if (preg_match('~^https?://~i', $value)) {
            $request = Request::create($value, 'GET');
            $site = Request::create(config('app.url'), 'GET');
            if ($request->getHttpHost() !== $site->getHttpHost() ||
                ! preg_match('~^scan/1/([0-9A-HJKMNP-TV-Z]{16})$~D', $request->path(), $matches) ||
                ! URL::hasValidRelativeSignature($request)) {
                $this->invalid('Deze QR-code is ongeldig. Gebruik zo nodig de Track & Trace-code.');
            }
            $parcel = $this->byCode($matches[1]);
            if ($request->query('afz') !== $parcel->sender_postcode ||
                $request->query('ontv') !== $parcel->recipient_postcode ||
                $request->query('rayon') !== $parcel->region_code) {
                $this->invalid('De QR-code past niet bij het etiket van dit pakket.');
            }

            return ['parcel' => $parcel, 'method' => 'qr'];
        }

        $code = strtoupper(preg_replace('/[\s-]+/', '', $value));

        return ['parcel' => $this->byCode($code), 'method' => 'handmatig'];
    }

    /**
     * Voor een statuswijziging moet de gescande code bij het pakket horen dat al op het scherm staat.
     */
    public function evidence(Parcel $parcel, ?string $input): string
    {
        $identified = $this->identify($input ?? '');
        if ($identified['parcel']->id !== $parcel->id) {
            $this->invalid('De ingevoerde code hoort bij een ander pakket.');
        }

        return $identified['method'];
    }

    /**
     * Ik zoek in de database op een code uit de tekenset die ik voor etiketten gebruik.
     */
    private function byCode(string $code): Parcel
    {
        if (preg_match('/^[0123456789ABCDEFGHJKMNPQRSTVWXYZ]{16}$/D', $code)) {
            $parcel = Parcel::query()->where('tracking_code', $code)->first();
            if ($parcel !== null) {
                return $parcel;
            }
        }

        $this->invalid('Geen pakket gevonden voor deze code. Controleer de 16 tekens op het etiket.');
    }

    /**
     * De medewerker krijgt een begrijpelijke foutmelding bij het scanveld.
     */
    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['scan' => $message]);
    }
}
