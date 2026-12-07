<table class="table table-sm table-hover mb-0 align-middle workspace-table">
    <caption class="visually-hidden">Items matching the current filters</caption>
    <thead class="table-light">
        <tr>
            <th scope="col" class="ps-2"><span class="visually-hidden">Selection</span></th>
            <th scope="col">Item</th>
            <th scope="col" class="d-none d-lg-table-cell">Collection</th>
            <th scope="col" class="d-none d-lg-table-cell">Workflow</th>
            <th scope="col" class="d-none d-lg-table-cell">Access</th>
            <th scope="col" class="d-none d-lg-table-cell">Content</th>
            <th scope="col" class="d-none d-lg-table-cell text-nowrap">Dates</th>
            <th scope="col"><span class="visually-hidden">Actions</span></th>
        </tr>
    </thead>
    <tbody>
        @foreach($items as $item)
            <tr data-item-id="{{ $item->id }}">
                <td class="ps-2">@include('admin.items._selection')</td>
                <th scope="row" class="fw-normal">
                    <div class="d-flex align-items-start gap-2">
                        @include('admin.items._thumbnail')
                        <div class="workspace-title">
                            @include('admin.items._title')
                            <div class="small text-body-secondary">{{ \App\Support\ItemWorkspace::MEDIA_TYPES[$item->item_type] ?? 'Other' }}</div>
                            <div class="d-lg-none small mt-1">
                                @include('admin.items._badges', ['kind' => 'status'])
                                @include('admin.items._badges', ['kind' => 'visibility'])
                                <div class="text-body-secondary my-1">{{ $item->collection?->title ?? ($item->collection_id ? 'Deleted collection' : 'Unassigned') }}</div>
                                @include('admin.items._readiness')
                                @include('admin.items._dates')
                            </div>
                        </div>
                    </div>
                </th>
                <td class="d-none d-lg-table-cell small">{{ $item->collection?->title ?? ($item->collection_id ? 'Deleted collection' : 'Unassigned') }}</td>
                <td class="d-none d-lg-table-cell">@include('admin.items._badges', ['kind' => 'status'])</td>
                <td class="d-none d-lg-table-cell">@include('admin.items._badges', ['kind' => 'visibility'])</td>
                <td class="d-none d-lg-table-cell">@include('admin.items._readiness')</td>
                <td class="d-none d-lg-table-cell">@include('admin.items._dates')</td>
                <td class="text-end pe-2">@include('admin.items._actions')</td>
            </tr>
        @endforeach
    </tbody>
</table>
