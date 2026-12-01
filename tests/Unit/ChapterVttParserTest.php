<?php

namespace Tests\Unit;

use App\Transcripts\ChapterVttParser;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ChapterVttParserTest extends TestCase
{
    public function test_collaborator_format_with_header_text_keywords_and_optional_ids(): void
    {
        $contents = "\xEF\xBB\xBF".str_replace("\n", "\r\n", <<<'VTT'
            WEBVTT Interview, 12/7/25

            chapter-1
            00:00:01.025 --> 00:02:31.250
            Café memories and early faith
            Keywords: Childhood memories, Faith
            Keywords New: Ramadan

            02:31.250 --> 04:47.000
            Religion and families
            Keywords New:

            04:47.000 --> 05:00.000
            Closing thoughts
            VTT);

        $chapters = (new ChapterVttParser)->parse($contents, 300.0);
        $this->assertSame([
            ['id' => 'chapter-1', 'start' => 1.025, 'end' => 151.25, 'title' => 'Café memories and early faith', 'keywords' => ['Childhood memories', 'Faith'], 'proposed_keywords' => ['Ramadan']],
            ['id' => null, 'start' => 151.25, 'end' => 287.0, 'title' => 'Religion and families', 'keywords' => [], 'proposed_keywords' => []],
            ['id' => null, 'start' => 287.0, 'end' => 300.0, 'title' => 'Closing thoughts', 'keywords' => [], 'proposed_keywords' => []],
        ], $chapters);
    }

    public static function invalidCues(): array
    {
        return [
            ['00:61.000 --> 02:00.000', 'Invalid chapter timing'],
            ['00:01.00 --> 00:02.000', 'Invalid chapter timing'],
            ['00:01.000 --> 00:00.000', 'end must be after'],
            ['00:01.000 --> 00:02.001', 'exceed the recording duration'],
        ];
    }

    #[DataProvider('invalidCues')]
    public function test_invalid_cues_identify_the_line(string $timing, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Line 3:');
        try {
            (new ChapterVttParser)->parse("WEBVTT\n\nchapter-1\n{$timing}\nTitle\n", 2);
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());

            throw $exception;
        }
    }
}
