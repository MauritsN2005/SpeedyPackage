{{-- De statuskeuzelijst komt op meerdere pagina's terug en bewaart de actieve keuze. --}}
@props(['options', 'selected' => ''])

<label>Status
    <select name="status">
        <option value="">Alle statussen</option>
        @foreach ($options as $status => $description)
            <option value="{{ $status }}" @selected($selected === $status)>{{ $description }}</option>
        @endforeach
    </select>
</label>
