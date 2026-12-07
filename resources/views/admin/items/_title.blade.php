@can('update', $item)
    <a class="fw-semibold link-body-emphasis link-offset-2" href="{{ route('items.edit', ['item' => $item, 'workspace' => $workspace]) }}">{{ $item->title }}</a>
@else
    <span class="fw-semibold">{{ $item->title }}</span>
@endcan
