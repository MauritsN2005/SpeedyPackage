{{-- Ik gebruik dezelfde knoppen voor vorige en volgende pagina bij verschillende overzichten. --}}
@props(['pages'])

@if ($pages->hasPages())
    <nav class="pagination" aria-label="Paginering">
        @if ($pages->previousPageUrl())
            <a class="button button-outline" href="{{ $pages->previousPageUrl() }}">Vorige</a>
        @endif
        <span class="muted">Pagina {{ $pages->currentPage() }} van {{ $pages->lastPage() }}</span>
        @if ($pages->nextPageUrl())
            <a class="button button-outline" href="{{ $pages->nextPageUrl() }}">Volgende</a>
        @endif
    </nav>
@endif
