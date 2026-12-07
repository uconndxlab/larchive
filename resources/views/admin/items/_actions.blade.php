<div class="dropdown">
    <button class="btn btn-sm btn-light border workspace-menu" type="button" data-bs-toggle="dropdown"
        aria-expanded="false" aria-label="Actions for {{ $item->title }}">
        <i class="bi bi-three-dots" aria-hidden="true"></i>
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        @can('view', $item)
            <li><a class="dropdown-item" href="{{ route('items.show', ['item' => $item, 'workspace' => $workspace]) }}">View item</a></li>
        @endcan
        @can('delete', $item)
            <li>
                <form action="{{ route('items.destroy', ['item' => $item, 'workspace' => $workspace]) }}" method="POST"
                    data-confirm-delete="{{ $item->title }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="dropdown-item text-danger">Delete item</button>
                </form>
            </li>
        @endcan
    </ul>
</div>
