{{-- Dit is de PDF-opmaak voor het terugsturen van een afgeleverd pakket. --}}
<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <title>Retourbon {{ $parcel->tracking_code }}</title>
    <style>
        @page { margin: 18mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11pt; color: #16261e; }
        .brand { font-size: 12pt; font-weight: bold; }
        h1 { font-size: 27pt; margin: 8pt 0; }
        h2 { font-size: 11pt; margin: 0 0 7pt; }
        .address { border: 1pt solid #aab6b0; padding: 12pt; margin: 12pt 0; }
        .track { font-family: DejaVu Sans Mono, monospace; }
    </style>
</head>
<body>
    <div class="brand">SpeedyPackage</div>
    <h1>Retourbon</h1>
    <p>Oorspronkelijke Track &amp; Trace <span class="track">{{ $parcel->displayCode() }}</span></p>
    <div class="address">
        <h2>Retouradres</h2>
        @if ($parcel->sender_company)
            <strong>{{ $parcel->sender_company }}</strong><br>
        @endif
        {{ $parcel->sender_name }}<br>
        {{ $parcel->sender_street }} {{ $parcel->sender_house_number }}<br>
        {{ substr_replace($parcel->sender_postcode, ' ', 4, 0) }} {{ $parcel->sender_city }}
    </div>
    <div class="address">
        <h2>Vertrekadres</h2>
        {{ $parcel->recipient_name }}<br>
        {{ $parcel->recipient_street }} {{ $parcel->recipient_house_number }}<br>
        {{ substr_replace($parcel->recipient_postcode, ' ', 4, 0) }} {{ $parcel->recipient_city }}
    </div>
    <p>Voeg deze bon toe aan het retourpakket.</p>
</body>
</html>
