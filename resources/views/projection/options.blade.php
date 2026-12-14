<div><label for="schedule-category">Categoría</label>
<select class="form-select" id="schedule-category" name="category">
    <option value="">Todas</option>
    @foreach($maps as $map)
        @foreach($map->categories as $category)
            <option data-map="{{ $map->id }}" value="{{ $category->id }}" @selected(request('category')==$category->id)>{{ $category->name }}</option>
        @endforeach
    @endforeach
</select></div>
<div><label for="schedule-sub">Subcategoría</label>
<select class="form-select" id="schedule-sub" name="subcategory">
    <option value="">Todas</option>
    @foreach($maps as $map)
        @foreach($map->categories as $category)
            <optgroup label="{{ $category->name }}" data-map="{{ $map->id }}" data-category="{{ $category->id }}">
                @foreach($category->subcategories as $sub)
                    <option value="{{ $sub->id }}" @selected(request('subcategory')==$sub->id)>{{ $sub->name }}</option>
                @endforeach
            </optgroup>
        @endforeach
    @endforeach
</select></div>
<div><label for="schedule-month">Mes inicial</label><select class="form-select" id="schedule-month" name="start_month">
@foreach(range(1,12) as $option)<option value="{{ $option }}" @selected($month===$option)>{{ today()->startOfYear()->month($option)->translatedFormat('F') }}</option>@endforeach
</select></div>
<div><label for="schedule-year">Año</label><input class="form-control" id="schedule-year" name="year" type="number" min="2000" max="2200" required value="{{ $year }}"></div>
<div><label for="schedule-size">Período</label><select class="form-select" id="schedule-size" name="months">
@foreach(array_unique([6,12,18,24,60,$months]) as $option)<option value="{{ $option }}" @selected($months===$option)>{{ $option }} meses</option>@endforeach
</select></div>
@push('scripts')
<script>
(() => {
    const map = document.getElementById('filter-map');
    const category = document.getElementById('schedule-category');
    const sub = document.getElementById('schedule-sub');
    function refresh() {
        for (const select of [document.getElementById('filter-type'), category, sub]) {
            for (const item of select.querySelectorAll('[data-map]')) {
                item.hidden = item.disabled = !!((map.value && item.dataset.map !== map.value) ||
                    (item.dataset.category && category.value && item.dataset.category !== category.value));
            }
            if (select.selectedOptions[0]?.closest('[disabled]')) select.value = '';
        }
    }
    map.addEventListener('change', refresh);
    category.addEventListener('change', refresh);
    refresh();
})();
</script>
@endpush
