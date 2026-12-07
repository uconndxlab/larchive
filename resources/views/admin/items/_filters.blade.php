@php
    $advancedFilters = array_intersect_key($workspace, array_flip(['visibility', 'item_type', 'transcript', 'chapters']));
@endphp

<form action="{{ route('admin.items.workspace') }}" method="GET" class="border rounded bg-body-tertiary p-3 mb-3">
    <input type="hidden" name="status" value="{{ $workspace['status'] }}">
    <input type="hidden" name="view" value="{{ $workspace['view'] }}">

    <div class="row g-2">
        <div class="col-12 col-lg-5">
            <label for="workspace-search" class="form-label small mb-1">Search items</label>
            <input type="search" id="workspace-search" name="search" class="form-control form-control-sm"
                value="{{ $workspace['search'] ?? '' }}" maxlength="255" placeholder="Title, slug, or description">
        </div>
        <div class="col-6 col-lg-4">
            <label for="workspace-collection" class="form-label small mb-1">Collection</label>
            <select class="form-select form-select-sm" id="workspace-collection" name="collection_id">
                <option value="">Any collection</option>
                <option value="0" @selected((string) ($workspace['collection_id'] ?? '') === '0')>Unassigned</option>
                @foreach($collections as $collection)
                    <option value="{{ $collection->id }}" @selected((string) ($workspace['collection_id'] ?? '') === (string) $collection->id)>
                        {{ $collection->title }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-lg-3">
            <label for="workspace-sort" class="form-label small mb-1">Sort by</label>
            <select class="form-select form-select-sm" id="workspace-sort" name="sort">
                @foreach(\App\Support\ItemWorkspace::SORTS as $value => [, , $label])
                    <option value="{{ $value }}" @selected($workspace['sort'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div @class(['col-12 col-lg collapse d-lg-block', 'show' => $advancedFilters]) id="workspace-advanced-filters">
            <div class="row g-2">
                @foreach([
                    'visibility' => ['Access', \App\Support\ItemWorkspace::VISIBILITIES],
                    'item_type' => ['Media type', \App\Support\ItemWorkspace::MEDIA_TYPES],
                    'transcript' => ['Transcript', ['yes' => 'Available', 'no' => 'Missing']],
                    'chapters' => ['Chapter index', ['yes' => 'Available', 'no' => 'Missing']],
                ] as $name => [$label, $options])
                    <div class="col-6 col-sm-3">
                        <label for="workspace-{{ $name }}" class="form-label small mb-1">{{ $label }}</label>
                        <select class="form-select form-select-sm" id="workspace-{{ $name }}" name="{{ $name }}">
                            <option value="">Any</option>
                            @foreach($options as $value => $option)
                                <option value="{{ $value }}" @selected(($workspace[$name] ?? '') === $value)>{{ $option }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="col-12 col-lg-auto d-flex flex-wrap gap-2 align-items-end">
            <button type="submit" class="btn btn-primary btn-sm">Apply filters</button>
            <button type="button" class="btn btn-outline-secondary btn-sm d-lg-none" data-bs-toggle="collapse"
                data-bs-target="#workspace-advanced-filters" aria-controls="workspace-advanced-filters"
                aria-expanded="{{ $advancedFilters ? 'true' : 'false' }}">More filters</button>
            @if($filtersInUse || $workspace['status'] !== 'all')
                <a class="btn btn-outline-secondary btn-sm"
                   href="{{ route('admin.items.workspace', ['view' => $workspace['view'], 'sort' => $workspace['sort']]) }}">Clear filters</a>
            @endif
        </div>
    </div>
</form>
