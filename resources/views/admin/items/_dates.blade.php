<div class="small text-body-secondary text-nowrap">
    @if($item->updated_at)
        <div>Updated <time datetime="{{ $item->updated_at->toAtomString() }}">{{ $item->updated_at->format('M j, Y') }}</time></div>
    @endif
    @if($item->created_at)
        <div>Created <time datetime="{{ $item->created_at->toAtomString() }}">{{ $item->created_at->format('M j, Y') }}</time></div>
    @endif
</div>
