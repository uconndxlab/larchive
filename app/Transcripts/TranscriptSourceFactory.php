<?php

namespace App\Transcripts;

use App\Models\Item;
use App\Models\Media;

/**
 * Factory for creating TranscriptSource instances.
 */
class TranscriptSourceFactory
{
    /**
     * Create a TranscriptSource for the given Item or Media.
     * Returns null if no transcript exists.
     */
    public static function create(Item|Media $source): ?TranscriptSource
    {
        if ($source instanceof Item) {
            $source = self::mediaFor($source);
        }

        if (! $source || $source->isChapterIndex()) {
            return null;
        }

        // Detect format if not set (for legacy transcripts)
        $format = $source->format ?: self::detectFormat($source);
        
        // Skip unsupported binary formats (PDF, DOC, DOCX)
        // These are accepted as transcript uploads but can't be parsed or converted to VTT
        // Older uploads may have been stored with format=txt even for documents.
        if (in_array($format, ['pdf', 'doc', 'docx'])
            || in_array(self::detectFormat($source), ['pdf', 'doc', 'docx'])) {
            return null;
        }

        return match ($format) {
            'ohms' => new OhmsTranscriptSource($source),
            'vtt' => new VttTranscriptSource($source),
            'srt' => new SrtTranscriptSource($source),
            'txt' => new PlainTextTranscriptSource($source),
            default => null,
        };
    }

    public static function mediaFor(Item $item): ?Media
    {
        // Retain the legacy factory's precedence for theme callers.
        return $item->media()->transcripts()->first() ?? ($item->transcript_id ? $item->transcript : null);
    }

    protected static function detectFormat(Media $media): string
    {
        $extension = strtolower(pathinfo($media->filename, PATHINFO_EXTENSION));
        $mimeType = $media->mime_type;

        return match ($extension) {
            'xml' => 'ohms',
            'vtt' => 'vtt',
            'srt' => 'srt',
            'txt' => 'txt',
            'pdf' => 'pdf',
            'doc' => 'doc',
            'docx' => 'docx',
            default => match ($mimeType) {
                'application/xml', 'text/xml' => 'ohms',
                'text/vtt' => 'vtt',
                'text/plain' => 'txt',
                'application/pdf' => 'pdf',
                'application/msword' => 'doc',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
                default => 'txt',
            },
        };
    }
}
