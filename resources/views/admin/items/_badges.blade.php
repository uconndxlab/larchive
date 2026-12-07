@if($kind === 'status')
    @php($tone = match ($item->status) {
        'published' => 'success',
        'in_review' => 'warning',
        'archived' => 'dark',
        default => 'secondary',
    })
    <span class="badge text-bg-{{ $tone }}">{{ \App\Support\ItemWorkspace::STATUSES[$item->status] ?? $item->status }}</span>
@else
    <span class="badge border text-body bg-body-tertiary">{{ \App\Support\ItemWorkspace::VISIBILITIES[$item->visibility] ?? $item->visibility }}</span>
@endif
