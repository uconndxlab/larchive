<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Media;
use App\Transcripts\ChapterVttParser;
use App\Support\ItemWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class ChapterIndexController extends Controller
{
    public function store(Request $request, Item $item, ChapterVttParser $parser)
    {
        $this->authorize('update', $item);
        $validated = $request->validateWithBag('chapterIndex', [
            'recording_id' => ['required', 'integer'],
            'chapter_index' => ['required', 'file', 'max:1024'],
        ]);
        $file = $validated['chapter_index'];
        $filename = mb_scrub($file->getClientOriginalName(), 'UTF-8');
        $filename = mb_substr(preg_replace('/[\x00-\x1f\x7f]/u', '_', $filename), 0, 255);
        $path = 'chapter-indexes/'.Str::uuid().'.vtt';
        $disk = Storage::disk('transcripts');
        $writeStarted = false;

        try {
            $contents = $file->get();
            DB::transaction(function () use ($disk, $item, $validated, $contents, $filename, $path, $parser, &$writeStarted) {
                $recording = $item->media()->whereKey($validated['recording_id'])->lockForUpdate()->first();
                if (! $recording?->isRecording()) {
                    throw ValidationException::withMessages(['recording_id' => 'Select an audio or video recording belonging to this item.'])->errorBag('chapterIndex');
                }
                try {
                    $chapters = $parser->parse($contents, $recording->duration_seconds);
                } catch (InvalidArgumentException $exception) {
                    throw ValidationException::withMessages(['chapter_index' => $exception->getMessage()])->errorBag('chapterIndex');
                }

                $writeStarted = true;
                if (! $disk->put($path, $contents)) {
                    throw new RuntimeException('Could not store chapter index.');
                }

                // Detach the old index only after validation and a successful file write.
                // Keep retired originals on the private disk for archival recovery.
                $previous = $recording->chapterIndex()->where('item_id', $item->id)->first();
                $metadata = ['chapters' => $chapters];
                if (isset($previous->metadata['visibility'])) {
                    $metadata['visibility'] = $previous->metadata['visibility'];
                }
                $previous?->delete();
                $recording->chapterIndex()->create([
                    'item_id' => $item->id,
                    'filename' => $filename,
                    'path' => $path,
                    'mime_type' => 'text/vtt',
                    'size' => strlen($contents),
                    'is_transcript' => false,
                    'format' => 'vtt',
                    'processing_status' => 'ready',
                    'metadata' => $metadata,
                ]);
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            if ($writeStarted) {
                try {
                    if (! Media::where('path', $path)->exists()) {
                        $disk->delete($path);
                    }
                } catch (Throwable $cleanupException) {
                    Log::warning('Could not clean up an uncommitted chapter index.', ['exception' => $cleanupException::class]);
                }
            }
            Log::error('Could not save a chapter index.', ['item_id' => $item->id, 'exception' => $exception::class]);

            throw ValidationException::withMessages(['chapter_index' => 'The chapter index could not be saved.'])->errorBag('chapterIndex');
        }

        return redirect()->route('items.edit', ['item' => $item, 'workspace' => ItemWorkspace::returnState($request->query('workspace'))])->with('chapterIndexStatus', 'Chapter index saved.');
    }

    public function download(Item $item, Media $chapter)
    {
        $this->authorize('update', $item);
        $this->authorizeChapter($item, $chapter);
        $disk = Storage::disk('transcripts');
        abort_unless($disk->exists($chapter->path), 404);

        return $disk->download($chapter->path, $chapter->filename, [
            'Content-Type' => 'text/vtt; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, Item $item, Media $chapter)
    {
        $this->authorize('update', $item);
        $this->authorizeChapter($item, $chapter);
        $chapter->delete();

        return redirect()->route('items.edit', ['item' => $item, 'workspace' => ItemWorkspace::returnState($request->query('workspace'))])->with('chapterIndexStatus', 'Chapter index removed.');
    }

    private function authorizeChapter(Item $item, Media $chapter): void
    {
        abort_unless($chapter->isChapterIndex() && $chapter->item_id === $item->id, 404);
        $recording = $item->media()->find($chapter->chapter_recording_id);
        abort_unless($recording?->isRecording(), 404);
        abort_unless($chapter->isVisibleTo(request()->user()) && $recording->isVisibleTo(request()->user()), 403);
    }
}
