<?php

namespace App\Transcripts;

use InvalidArgumentException;

class ChapterVttParser
{
    private const TIMESTAMP = '(?:[0-9]{2,}:)?[0-5][0-9]:[0-5][0-9]\.[0-9]{3}';

    public function parse(string $contents, ?float $duration = null): array
    {
        if (! mb_check_encoding($contents, 'UTF-8') || str_contains($contents, "\0")) {
            throw new InvalidArgumentException('The chapter index must be UTF-8 text.');
        }

        $contents = preg_replace('/^\xEF\xBB\xBF/', '', str_replace(["\r\n", "\r"], "\n", $contents));
        $blocks = preg_split('/\n(?:[ \t]*\n)+/', rtrim($contents, "\n\t "), -1, PREG_SPLIT_OFFSET_CAPTURE);
        [$header] = array_shift($blocks);
        if (! preg_match('/\AWEBVTT(?:[ \t][^\n]*)?\z/', $header) || str_contains($header, '-->')) {
            throw new InvalidArgumentException('Expected a WEBVTT header followed by a blank line.');
        }

        $chapters = [];
        $line = 1;
        $previousOffset = 0;
        foreach ($blocks as [$block, $offset]) {
            $line += substr_count($contents, "\n", $previousOffset, $offset - $previousOffset);
            $previousOffset = $offset;
            if (preg_match('/\ANOTE(?:[ \t\n]|\z)/', $block)) {
                continue;
            }

            $chapter = $this->cue(explode("\n", $block), $line);
            if ($chapters && $chapter['start'] < $chapters[array_key_last($chapters)]['start']) {
                throw new InvalidArgumentException("Line {$line}: Chapter starts must be in chronological order.");
            }
            if ($duration > 0 && ($chapter['start'] >= $duration || $chapter['end'] > $duration)) {
                throw new InvalidArgumentException("Line {$line}: Chapter timestamps exceed the recording duration of {$duration} seconds.");
            }
            $chapters[] = $chapter;
        }

        if (! $chapters) {
            throw new InvalidArgumentException('The chapter index must contain at least one chapter.');
        }

        return $chapters;
    }

    private function cue(array $lines, int $line): array
    {
        $first = trim(array_shift($lines));
        $id = str_contains($first, '-->') ? null : $first;
        $timing = $id === null ? $first : trim(array_shift($lines) ?? '');
        $timestamp = self::TIMESTAMP;
        if (! preg_match("/\\A({$timestamp})[ \t]+-->[ \t]+({$timestamp})(?:[ \t]+[^ \t:]+:[^ \t]+)*\\z/", $timing, $matches)) {
            throw new InvalidArgumentException("Line {$line}: Invalid chapter timing. Use HH:MM:SS.mmm --> HH:MM:SS.mmm.");
        }

        $start = $this->seconds($matches[1]);
        $end = $this->seconds($matches[2]);
        if (! is_finite($end) || $end <= $start) {
            throw new InvalidArgumentException("Line {$line}: The chapter end must be after its start.");
        }

        $title = trim(array_shift($lines) ?? '');
        if ($title === '' || str_contains($title, '-->') || preg_match('/^Keywords(?: New)?:/i', $title)) {
            throw new InvalidArgumentException("Line {$line}: Expected a chapter title after the timestamps.");
        }

        $keywords = [];
        foreach ($lines as $text) {
            if (! preg_match('/^Keywords( New)?:[ \t]*(.*)$/i', trim($text), $matches)) {
                throw new InvalidArgumentException("Line {$line}: Expected Keywords: or Keywords New: after the title.");
            }
            $key = $matches[1] === '' ? 'keywords' : 'proposed_keywords';
            if (isset($keywords[$key])) {
                throw new InvalidArgumentException("Line {$line}: The chapter repeats a keyword field.");
            }
            $keywords[$key] = array_values(array_filter(array_map('trim', explode(',', $matches[2])), 'strlen'));
        }

        return [
            'id' => $id,
            'start' => $start,
            'end' => $end,
            'title' => $title,
            'keywords' => $keywords['keywords'] ?? [],
            'proposed_keywords' => $keywords['proposed_keywords'] ?? [],
        ];
    }

    private function seconds(string $timestamp): float
    {
        $seconds = 0.0;
        foreach (explode(':', $timestamp) as $part) {
            $seconds = $seconds * 60 + (float) $part;
        }

        return $seconds;
    }
}
