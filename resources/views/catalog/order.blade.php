@php($previous = $siblings->get($index - 1))
@php($next = $siblings->get($index + 1))
<button type="button" data-order="-1" aria-label="Subir {{ $name }}" title="Subir" @disabled(! $previous || App\Services\DoctrineCatalog::reserved($previous->$nameField))>↑</button>
<button type="button" data-order="1" aria-label="Bajar {{ $name }}" title="Bajar" @disabled(! $next || App\Services\DoctrineCatalog::reserved($next->$nameField))>↓</button>
