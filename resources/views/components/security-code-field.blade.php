{{-- Dit veld geeft de gebruiker plek voor de beveiligingscode en toont de foutmelding bij dat veld. --}}
@props(['error' => '', 'autofocus' => false])

<label>Beveiligingscode
    <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required
        @if ($error) aria-invalid="true" aria-describedby="security-code-error" @endif
        @if ($autofocus) autofocus @endif>
</label>
@if ($error)
    <p id="security-code-error" class="notice notice-error" role="alert">{{ $error }}</p>
@endif
