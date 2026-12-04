{{-- Dit stukje formulier wordt bij aanmaken en bewerken gebruikt. Bij de rol Koerier hoort ook een rayon. --}}
<label>Rol
    <select name="role" data-account-role required>
        @foreach (\App\Models\User::Roles as $value => $label)
            <option value="{{ $value }}" @selected(old('role', $selectedRole) === $value)>{{ $label }}</option>
        @endforeach
    </select>
</label>
<label data-account-region>Rayon voor de koerier
    <select name="region_code">
        <option value="">Kies een rayon</option>
        @foreach ($regions as $region)
            <option value="{{ $region->code }}" @selected(old('region_code', $selectedRegion) === $region->code)>{{ $region->name }}</option>
        @endforeach
    </select>
</label>
