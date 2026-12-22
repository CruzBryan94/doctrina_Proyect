@if(App\Services\DoctrineCatalog::reserved($name))
    <span class="catalog-lock"><i class="fas fa-lock" aria-hidden="true"></i> Protegido</span>
@else
    <div class="catalog-actions-inline">
        @unless($hideOrder ?? false)
            @include('catalog.order')
        @endunless
        <button type="button" data-command="edit" aria-label="Editar o mover {{ $name }}" title="Editar o mover"><i class="fas fa-pen" aria-hidden="true"></i></button>
        <button type="button" data-command="delete" aria-label="Eliminar {{ $name }}" title="Eliminar"><i class="fas fa-trash-alt" aria-hidden="true"></i></button>
    </div>
@endif
