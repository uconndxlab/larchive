@php
    $recordings = $item->media->load('chapterIndex')->filter(fn ($media) => $media->isRecording());
@endphp

<section class="mb-4" aria-labelledby="chapter-index-heading">
    <h6 id="chapter-index-heading">Chapter Indexes</h6>
    @forelse($recordings as $recording)
        @php($chapter = $recording->chapterIndex)
        <div class="border rounded p-3 mb-2">
            <p class="mb-2"><strong>{{ $recording->filename }}</strong> <small class="text-muted">Media #{{ $recording->id }}</small></p>
            @if($chapter)
                <p class="mb-2">Attached index: {{ $chapter->filename }}</p>
                <details class="mb-2">
                    <summary>Preview chapters</summary>
                    <ol class="mt-2 mb-0">
                        @foreach($chapter->metadata['chapters'] ?? [] as $cue)
                            <li>
                                <strong>{{ $cue['title'] }}</strong>
                                <span>({{ $cue['start'] }}–{{ $cue['end'] }} s)</span>
                                @if($recording->duration_seconds > 0 && $cue['end'] > $recording->duration_seconds)
                                    <span class="text-danger">Exceeds the recording duration</span>
                                @endif
                                @if($cue['keywords'])
                                    <div>Keywords: {{ implode(', ', $cue['keywords']) }}</div>
                                @endif
                                @if($cue['proposed_keywords'])
                                    <div>Proposed keywords: {{ implode(', ', $cue['proposed_keywords']) }}</div>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </details>
                <div class="d-flex gap-2 mb-3">
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('items.chapters.download', [$item, $chapter]) }}">Download original</a>
                    <form method="POST" action="{{ route('items.chapters.destroy', ['item' => $item, 'chapter' => $chapter, 'workspace' => $workspace ?? []]) }}">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger" type="submit">Remove index</button>
                    </form>
                </div>
            @else
                <p class="text-muted mb-2">No chapter index attached.</p>
            @endif

            <form method="POST" action="{{ route('items.chapters.store', ['item' => $item, 'workspace' => $workspace ?? []]) }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="recording_id" value="{{ $recording->id }}">
                <label for="chapter-index-{{ $recording->id }}" class="form-label">
                    {{ $chapter ? 'Replace chapter index' : 'Upload chapter index' }}
                </label>
                <div class="input-group input-group-sm">
                    <input id="chapter-index-{{ $recording->id }}" class="form-control" name="chapter_index" type="file" accept=".vtt,.txt" required>
                    <button type="submit" class="btn btn-outline-primary">{{ $chapter ? 'Replace' : 'Upload' }}</button>
                </div>
            </form>
        </div>
    @empty
        <p class="text-muted">Attach an audio or video recording before adding a chapter index.</p>
    @endforelse
</section>
