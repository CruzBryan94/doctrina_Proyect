@foreach(['success' => 'success', 'error' => 'danger'] as $key => $style)
    @if(session($key))
        <div class="alert alert-{{ $style }} alert-dismissible mt-2" role="alert">
            {{ session($key) }}
            <button type="button" class="close" data-dismiss="alert" aria-label="Cerrar mensaje"><span aria-hidden="true">&times;</span></button>
        </div>
    @endif
@endforeach
