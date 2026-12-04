{{-- Deze Blade-view wordt als PDF afgedrukt met de opgeslagen adressen, pakketcode en QR-code. --}}
<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <title>SpeedyPackage verzendetiket {{ $parcel->tracking_code }}</title>
    <style>
        @page { margin: 7mm; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 9pt; line-height: 1.15; color: #16261e; }
        h1 { font-size: 16pt; margin: 0 0 3pt; }
        .print-date { font-size: 8pt; margin: 0 0 5pt; }
        h2 { font-size: 8pt; text-transform: uppercase; margin: 0 0 3pt; }
        .address { border: 0.5pt solid #aab6b0; padding: 5pt; margin: 0 0 5pt; overflow-wrap: break-word; }
        .recipient { border-width: 1pt; font-size: 10pt; }
        .label-footer { width: 100%; border-collapse: collapse; page-break-inside: avoid; }
        .details { font-size: 8pt; vertical-align: middle; }
        .scan { width: 103pt; text-align: right; }
        .scan img { display: block; width: 103pt; height: 103pt; }
        .code { font-family: DejaVu Sans Mono, monospace; font-size: 10pt; margin: 6pt 0 0; }
        .compact .address { font-size: 8pt; line-height: 1.05; padding: 4pt; }
    </style>
</head>
<body @class(['compact' => $compact])>
    <h1>SpeedyPackage</h1>
    <p class="print-date">Datum {{ $printDate }}</p>
    <div class="address recipient">
        <h2>Ontvanger</h2>
        <strong>{{ $parcel->recipient_name }}</strong><br>
        {{ $parcel->recipient_street }} {{ $parcel->recipient_house_number }}<br>
        {{ substr_replace($parcel->recipient_postcode, ' ', 4, 0) }} {{ $parcel->recipient_city }}
    </div>
    <div class="address">
        <h2>Afzender</h2>
        @if ($parcel->sender_company)
            <strong>{{ $parcel->sender_company }}</strong><br>
        @endif
        {{ $parcel->sender_name }}<br>
        {{ $parcel->sender_street }} {{ $parcel->sender_house_number }}<br>
        {{ substr_replace($parcel->sender_postcode, ' ', 4, 0) }} {{ $parcel->sender_city }}
    </div>
    <table class="label-footer" role="presentation">
        <tr>
            <td class="details">
                Rayon {{ $parcel->region_code }} · Sorteervak {{ $parcel->region->sorting_bin }}
                @if ($details)
                    <br>{{ config('speedypackage.parcel_types.'.$details->parcel_type) }} · {{ $details->weight_grams }} g
                    <br>{{ $details->length_cm }} × {{ $details->width_cm }} × {{ $details->height_cm }} cm
                @endif
                <p class="code">{{ $parcel->displayCode() }}</p>
            </td>
            <td class="scan"><img src="data:image/svg+xml;base64,{{ $qr }}" alt="QR-code"></td>
        </tr>
    </table>
</body>
</html>
