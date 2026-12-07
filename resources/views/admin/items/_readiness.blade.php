<span class="d-inline-flex gap-1 text-nowrap">
    @foreach([
        [$item->has_recording, 'mic', 'Recording'],
        [$item->has_transcript, 'file-earmark-text', 'Transcript'],
        [$item->has_chapters, 'list-ol', 'Chapter index'],
        [$item->workspace_featured_image_id || $item->workspace_image_id, 'image', 'Thumbnail'],
    ] as [$available, $icon, $label])
        @php($state = $available ? 'available' : 'missing')
        <span @class(['workspace-indicator', 'text-success' => $available, 'workspace-indicator-missing text-body-secondary' => ! $available])
              title="{{ $label }} {{ $state }}" @if($icon === 'image') data-thumbnail-indicator @endif>
            <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
            <span class="visually-hidden">{{ $label }} {{ $state }}</span>
        </span>
    @endforeach
</span>
