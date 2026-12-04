{{-- Het blok geeft de accountschermen dezelfde breedte en indeling. --}}
@props(['title', 'description' => null])

<section class="auth-panel panel">
    <h1>{{ $title }}</h1>
    @if ($description)
        <p class="muted">{{ $description }}</p>
    @endif
    {{ $slot }}
</section>
