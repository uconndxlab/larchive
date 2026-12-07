<div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-2">
    @foreach($items as $item)
        <div class="col" data-item-id="{{ $item->id }}">
            <article class="card h-100">
                <div class="card-body p-2">
                    <div class="d-flex align-items-start gap-2">
                        @include('admin.items._selection')
                        @include('admin.items._thumbnail')
                        <div class="flex-grow-1 workspace-title">
                            <h2 class="h6 mb-1">@include('admin.items._title')</h2>
                            <div class="small text-body-secondary">
                                {{ \App\Support\ItemWorkspace::MEDIA_TYPES[$item->item_type] ?? 'Other' }} · {{ $item->collection?->title ?? ($item->collection_id ? 'Deleted collection' : 'Unassigned') }}
                            </div>
                            <div class="my-1">
                                @include('admin.items._badges', ['kind' => 'status'])
                                @include('admin.items._badges', ['kind' => 'visibility'])
                            </div>
                            @include('admin.items._readiness')
                            @include('admin.items._dates')
                        </div>
                        @include('admin.items._actions')
                    </div>
                </div>
            </article>
        </div>
    @endforeach
</div>
