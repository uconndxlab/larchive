<?php

namespace App\Support;

use App\Models\Item;
use App\Models\Media;
use App\Services\TranscriptStorage;
use App\Transcripts\OhmsTranscriptSource;
use App\Transcripts\TranscriptSourceFactory;
use Illuminate\Support\Facades\Gate;

class OralHistory
{
    /** Return the recording, transcript and chapter data visible to the current visitor. */
    public static function forItem(Item $item): array
    {
        if (! Gate::allows('view', $item)) {
            return ['recordings' => [], 'transcript' => null];
        }

        $user = auth()->user();
        $recordings = $item->media()->with('chapterIndex')->get()
            ->filter(fn (Media $media) => $media->isVisibleTo($user) && $media->isRecording())
            ->map(function (Media $media) use ($item, $user) {
                $index = $media->chapterIndex;

                return [
                    'media' => $media->withoutRelations()->makeHidden(['path', 'transcript_text', 'transcript_segments']),
                    'playback_url' => route('media.stream', $media),
                    'duration_seconds' => $media->duration_seconds,
                    'chapters' => $index && $index->item_id === $item->id && $index->isVisibleTo($user)
                        ? ($index->metadata['chapters'] ?? []) : [],
                ];
            })->values()->all();

        return ['recordings' => $recordings, 'transcript' => self::transcript($item)];
    }

    private static function transcript(Item $item): ?array
    {
        $media = $item->transcript ?? TranscriptSourceFactory::mediaFor($item);
        $user = auth()->user();
        if ($media && ($media->item_id !== $item->id || $media->isChapterIndex() || ! $media->isVisibleTo($user))) {
            return null;
        }
        if (! $media) {
            return empty($item->ohms_json) ? null : [
                'format' => 'ohms',
                'text' => $item->ohms_json['transcript'] ?? null,
                'segments' => [],
                'ohms_index' => $item->ohms_json['segments'] ?? [],
                'download_url' => null,
            ];
        }

        $extension = strtolower(pathinfo($media->filename, PATHINFO_EXTENSION));
        $format = in_array($extension, ['pdf', 'doc', 'docx'], true) ? $extension : ($media->format ?: $extension);
        $isOhms = in_array($format, ['ohms', 'xml'], true);
        $source = $isOhms || $media->transcript_segments === null ? TranscriptSourceFactory::create($media) : null;
        $segments = $media->transcript_segments ?? $source?->segments() ?? [];
        $text = $media->transcript_text;
        if ($isOhms && ($text === null || $media->transcript_extracted_at !== null)) {
            // The OHMS extraction cache can contain only index excerpts.
            $text = ($source instanceof OhmsTranscriptSource ? $source->fullText() : null)
                ?? ($item->ohms_json['transcript'] ?? null);
        } elseif ($text === null && $source) {
            $contents = TranscriptStorage::diskFor($media->path)->get($media->path);
            $text = $contents === null ? null : mb_scrub($contents, 'UTF-8');
        }

        return [
            'format' => $isOhms ? 'ohms' : $format,
            'text' => $text,
            'segments' => $segments,
            'ohms_index' => $isOhms ? ($item->ohms_json['segments'] ?? []) : [],
            'download_url' => $user ? route('transcripts.download', $media) : null,
        ];
    }
}
