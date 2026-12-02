<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <title>SpeedyPackage verzendetiket {{ $parcel->tracking_code }}</title>
    <style>
        @page { margin: 9mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #16261e; }
        h1 { font-size: 16pt; margin: 0 0 4pt; }
        h2 { font-size: 8pt; text-transform: uppercase; margin: 0 0 3pt; }
        .address { border: 0.5pt solid #aab6b0; padding: 6pt; margin: 0 0 5pt; overflow-wrap: break-word; }
        .recipient { border-width: 1pt; font-size: 10pt; }
        .details { font-size: 8pt; margin: 6pt 0 4pt; }
        .scan { text-align: center; }
        .scan img { width: 103pt; height: 103pt; }
        .code { font-family: DejaVu Sans Mono, monospace; font-size: 11pt; margin: 3pt 0 0; }
    </style>
</head>
<body>
    <h1>SpeedyPackage</h1>
    <div class="address recipient">
        <h2>Ontvanger</h2>
        <strong>{{ $parcel->recipient_name }}</strong><br>
        {{ $parcel->recipient_street }} {{ $parcel->recipient_house_number }}<br>
        {{ substr_replace($parcel->recipient_postcode, ' ', 4, 0) }} {{ $parcel->recipient_city }}
    </div>
    <div class="address">
        <h2>Afzender</h2>
        {{ $parcel->sender_name }}<br>
        {{ $parcel->sender_street }} {{ $parcel->sender_house_number }}<br>
        {{ substr_replace($parcel->sender_postcode, ' ', 4, 0) }} {{ $parcel->sender_city }}
    </div>
    <div class="details">
        Rayon {{ $parcel->region_code }} · Sorteervak {{ $parcel->region->sorting_bin }}
        @if ($details)
            <br>{{ config('speedypackage.parcel_types.'.$details->parcel_type) }} · {{ $details->weight_grams }} g
            <br>{{ $details->length_cm }} × {{ $details->width_cm }} × {{ $details->height_cm }} cm
        @endif
    </div>
    <div class="scan">
        <img src="data:image/svg+xml;base64,{{ $qr }}" alt="QR-code">
        <p class="code">{{ $parcel->displayCode() }}</p>
    </div>
</body>
</html>
