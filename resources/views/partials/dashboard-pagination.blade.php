@if ($paginator->hasPages())
<nav class="dashboard-pagination" aria-label="Paginación de manuales">
    <p>Mostrando {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} de {{ $paginator->total() }} resultados</p>
    <ul class="pagination">
        <li class="page-item {{ $paginator->onFirstPage() ? 'disabled' : '' }}"><a class="page-link" href="{{ $paginator->previousPageUrl() ?? '#' }}" @if($paginator->onFirstPage()) aria-disabled="true" tabindex="-1" @endif rel="prev">Anterior</a></li>
        @foreach ($elements as $element)
            @if(is_string($element))<li class="page-item disabled"><span class="page-link">{{ $element }}</span></li>@endif
            @if(is_array($element))
                @foreach($element as $page => $url)
                    <li class="page-item {{ $page == $paginator->currentPage() ? 'active' : '' }}"><a class="page-link" href="{{ $url }}" @if($page == $paginator->currentPage()) aria-current="page" @endif>{{ $page }}</a></li>
                @endforeach
            @endif
        @endforeach
        <li class="page-item {{ $paginator->hasMorePages() ? '' : 'disabled' }}"><a class="page-link" href="{{ $paginator->nextPageUrl() ?? '#' }}" @unless($paginator->hasMorePages()) aria-disabled="true" tabindex="-1" @endunless rel="next">Siguiente</a></li>
    </ul>
</nav>
@endif
