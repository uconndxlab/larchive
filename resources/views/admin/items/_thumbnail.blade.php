@php
    $thumbnailId = $item->workspace_featured_image_id ?? $item->workspace_image_id;
    $typeIcon = match ($item->item_type) {
        'audio' => 'soundwave',
        'video' => 'camera-video',
        'image' => 'image',
        'document' => 'file-earmark-text',
        default => 'file-earmark',
    };
@endphp
<span class="workspace-thumbnail position-relative d-inline-flex align-items-center justify-content-center bg-body-tertiary border rounded text-body-secondary"
      aria-hidden="true">
    <i class="bi bi-{{ $typeIcon }}"></i>
    @if($thumbnailId)
        <img src="{{ route('media.stream', $thumbnailId) }}" alt="" loading="lazy" decoding="async"
            class="position-absolute top-0 start-0 w-100 h-100 rounded object-fit-cover" data-workspace-thumbnail>
    @endif
</span>
