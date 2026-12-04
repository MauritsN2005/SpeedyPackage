{{-- De gebruiker kan een camera of foto gebruiken, of de Track & Trace-code uit het etiket overnemen. --}}
@props(['value' => null])

<div class="scan-input" data-scanner>
    <label>Track &amp; Trace-code of gescande QR-link
        <input name="scan" data-scan-value value="{{ old('scan', $value) }}" maxlength="1600"
               autocomplete="off" autocapitalize="characters" spellcheck="false" required
               placeholder="Code van het etiket">
    </label>
    <div class="scan-controls">
        <button type="button" class="button button-outline" data-start-camera>Camera openen</button>
        <button type="button" class="button button-outline" data-open-photo>Foto scannen</button>
        <button type="button" class="button button-quiet" data-stop-camera hidden>Camera sluiten</button>
    </div>
    <input type="file" data-scan-photo accept="image/*" capture="environment" hidden>
    <video data-camera playsinline muted hidden aria-label="Camera voor de QR-code"></video>
    <p data-camera-status class="field-status" role="status"></p>
</div>
