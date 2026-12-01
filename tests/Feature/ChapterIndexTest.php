<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Media;
use App\Models\User;
use App\Support\OralHistory;
use App\Transcripts\TranscriptSourceFactory;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChapterIndexTest extends TestCase
{
    use RefreshDatabase;

    private const VTT = "WEBVTT Interview\n\nintro\n00:00.125 --> 00:04.500\n<em>Introduction</em>\nKeywords: History\nKeywords New: New term\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('transcripts');
    }

    public function test_admin_can_attach_preview_download_replace_and_remove_without_affecting_the_recording_or_transcript(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $item = $this->item();
        $recording = $this->recording($item, 'interview.mp3');
        $original = "WEBVTT\n\n00:00.000 --> 00:04.000\nSpeaker: Original spoken words\n";
        $transcript = $this->transcript($item, 'transcript.vtt', $original, 'text/vtt');
        $expectedApi = $this->getJson("/api/v1/items/{$item->id}/transcript")->assertOk()->json();

        $this->assertSame([], OralHistory::forItem($item)['recordings'][0]['chapters']);
        $this->upload($item, $recording)->assertSessionHasNoErrors()->assertRedirect(route('items.edit', $item));
        $chapter = $recording->chapterIndex()->sole();
        $this->assertNull(TranscriptSourceFactory::create($chapter));
        $this->assertSame([$recording->id, $transcript->id], $item->media()->pluck('id')->all());
        Storage::disk('public')->assertMissing($chapter->path);
        $this->get(route('items.edit', $item))->assertOk()->assertSee('Chapter index saved.');
        $this->get(route('items.media.index', $item))->assertOk()->assertSee('Preview chapters')->assertSee('<em>Introduction</em>');
        $response = $this->get(route('items.chapters.download', [$item, $chapter]))->assertOk()->assertDownload('draft.vtt.txt');
        $this->assertSame(self::VTT, $response->streamedContent());
        $this->getJson("/api/v1/items/{$item->id}/transcript")->assertExactJson($expectedApi);
        $this->assertDatabaseCount('terms', 0);

        $this->upload($item, $recording, str_replace('04.500', '08.500', self::VTT))
            ->assertSessionHasErrorsIn('chapterIndex', 'chapter_index');
        $this->upload($item, $recording, 'WEBVTT malformed')->assertSessionHasErrorsIn('chapterIndex', 'chapter_index');
        $this->assertSame($chapter->id, $recording->chapterIndex()->sole()->id);
        $this->assertSame(self::VTT, Storage::disk('transcripts')->get($chapter->path));

        $this->upload($item, $recording, str_replace('Introduction', 'Replacement', self::VTT))->assertSessionHasNoErrors();
        $replacement = $recording->chapterIndex()->sole();
        $this->assertNotSame($chapter->id, $replacement->id);
        $this->assertSame('<em>Replacement</em>', OralHistory::forItem($item)['recordings'][0]['chapters'][0]['title']);
        $this->get(route('items.chapters.download', [$item, $chapter]))->assertNotFound();

        $this->delete(route('items.chapters.destroy', [$item, $replacement]))->assertRedirect(route('items.edit', $item));
        $this->assertNull($recording->chapterIndex()->first());
        Storage::disk('transcripts')->assertExists([$chapter->path, $replacement->path]);
        $this->assertSame($transcript->id, $item->fresh()->transcript_id);
        $this->assertSame($original, Storage::disk('transcripts')->get($transcript->path));
        $this->assertSame($expectedApi['text'], $transcript->fresh()->transcript_text);
        $this->assertSame('recording bytes', Storage::disk('public')->get($recording->path));
    }

    public function test_indexes_are_associated_by_recording_and_cannot_cross_items(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $item = $this->item();
        $first = $this->recording($item, 'one.mp3');
        $second = $this->recording($item, 'two.mp3');
        $other = $this->item();
        $otherRecording = $this->recording($other, 'other.mp3');
        $this->upload($item, $otherRecording)->assertSessionHasErrorsIn('chapterIndex', 'recording_id');
        $this->upload($item, $second)->assertSessionHasNoErrors();
        $this->upload($item, $first, str_replace('Introduction', 'First recording', self::VTT))->assertSessionHasNoErrors();

        [$one, $two] = OralHistory::forItem($item)['recordings'];
        $this->assertSame($first->id, $one['media']->id);
        $this->assertSame('<em>First recording</em>', $one['chapters'][0]['title']);
        $this->assertSame($second->id, $two['media']->id);
        $this->assertSame('<em>Introduction</em>', $two['chapters'][0]['title']);
        $this->assertArrayNotHasKey('path', $two['media']->toArray());
        $chapter = $second->chapterIndex()->sole();
        $this->get(route('items.chapters.download', [$other, $chapter]))->assertNotFound();
        $this->delete(route('items.chapters.destroy', [$other, $chapter]))->assertNotFound();
        $this->delete(route('media.destroy', $chapter))->assertNotFound();
        $this->delete(route('media.destroy', $second))->assertOk();
        $this->assertModelMissing($chapter);
        $this->assertModelExists($first->chapterIndex()->sole());
        Storage::disk('transcripts')->assertExists($chapter->path);
    }

    public function test_storage_failure_leaves_the_current_index_attached(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $item = $this->item();
        $recording = $this->recording($item, 'interview.mp3');
        $this->upload($item, $recording)->assertSessionHasNoErrors();
        $chapter = $recording->chapterIndex()->sole();

        $disk = Storage::disk('transcripts');
        $failedDisk = Mockery::mock($disk);
        $failedDisk->expects('put')->andReturnFalse();
        $failedDisk->expects('delete')->andReturnTrue();
        Storage::set('transcripts', $failedDisk);

        $this->upload($item, $recording)->assertSessionHasErrorsIn('chapterIndex', 'chapter_index');
        $this->assertSame($chapter->id, $recording->chapterIndex()->sole()->id);
        $this->assertSame(self::VTT, $disk->get($chapter->path));
    }

    public function test_access_checks_the_item_transcript_recording_and_chapter_independently(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'contributor']);
        $item = $this->item();
        $recording = $this->recording($item, 'interview.mp3');
        $transcript = $this->transcript($item, 'interview.txt', 'Full transcript', 'text/plain');
        $this->actingAs($admin);
        $this->upload($item, $recording)->assertSessionHasNoErrors();
        $chapter = $recording->chapterIndex()->sole();
        $this->assertSame(['History'], OralHistory::forItem($item)['recordings'][0]['chapters'][0]['keywords']);
        $recording->update(['metadata' => ['visibility' => 'authenticated']]);
        $transcript->update(['metadata' => ['visibility' => 'hidden']]);

        $this->app['auth']->forgetGuards();
        $this->assertSame(['recordings' => [], 'transcript' => null], OralHistory::forItem($item->fresh()));
        $this->getJson(route('media.stream', $recording))->assertForbidden();

        $this->actingAs($user);
        $this->getJson(route('transcripts.download', $transcript))->assertForbidden();
        $this->getJson(route('transcripts.captions', $transcript))->assertForbidden();
        $this->getJson("/api/v1/items/{$item->id}/transcript")->assertNotFound();
        $this->getJson(route('items.chapters.download', [$item, $chapter]))->assertForbidden();
        $this->deleteJson(route('items.chapters.destroy', [$item, $chapter]))->assertForbidden();
        $this->upload($item, $recording)->assertForbidden();
        $this->getJson(route('media.stream', $chapter))->assertNotFound();
        $this->getJson(route('vtt.serve', ['path' => $chapter->path]))->assertNotFound();
        $this->getJson(route('transcripts.captions', $chapter))->assertNotFound();

        $this->get(route('media.stream', $recording), ['Range' => 'bytes=0-3'])->assertStatus(206);
        $this->assertNotEmpty(OralHistory::forItem($item->fresh())['recordings'][0]['chapters']);
        $chapter->update(['metadata' => ['visibility' => 'hidden'] + $chapter->metadata]);
        $this->assertSame([], OralHistory::forItem($item->fresh())['recordings'][0]['chapters']);

        $item->update(['visibility' => 'hidden']);
        $this->assertSame(['recordings' => [], 'transcript' => null], OralHistory::forItem($item->fresh()));
        $this->getJson(route('media.stream', $recording))->assertForbidden();
    }

    public static function ordinaryTranscripts(): array
    {
        return [
            'WebVTT' => ['vtt', 'text/vtt', "WEBVTT\n\n00:00:01.250 --> 00:00:02.500\nSpeaker: Original words\n"],
            'SRT' => ['srt', 'application/x-subrip', "1\n00:00:01,250 --> 00:00:02,500\nSpeaker: Original words\n"],
        ];
    }

    #[DataProvider('ordinaryTranscripts')]
    public function test_ordinary_timed_transcripts_keep_their_segments_and_format(string $format, string $mime, string $contents): void
    {
        $item = $this->item();
        $this->transcript($item, "interview.{$format}", $contents, $mime);
        $source = TranscriptSourceFactory::create($item);
        $this->assertSame($format, $source->format());
        $this->assertSame('Speaker: Original words', $source->segments()[0]['text']);
        $this->assertSame(1.25, $source->segments()[0]['start']);
        $this->assertSame($source->segments(), OralHistory::forItem($item)['transcript']['segments']);
    }

    public function test_full_ohms_text_is_separate_from_index_excerpts(): void
    {
        $item = $this->item();
        $this->transcript($item, 'interview.xml', <<<'XML'
            <ohms><record>
              <transcript>Speaker: The complete original transcript.</transcript>
              <index><point><time>00:03</time><title>Introduction</title>
                <partial_transcript>A short excerpt</partial_transcript>
              </point></index>
            </record></ohms>
            XML, 'application/xml', 'ohms');
        $source = TranscriptSourceFactory::create($item);
        $this->assertSame('ohms', $source->format());
        $this->assertSame('A short excerpt', $source->segments()[0]['text']);
        $presentation = OralHistory::forItem($item)['transcript'];
        $this->assertSame('Speaker: The complete original transcript.', $presentation['text']);
        $this->assertEquals($source->segments(), $presentation['segments']);
    }

    public function test_document_transcripts_use_cached_text_and_keep_their_download_link(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        foreach (['doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'] as $extension => $mime) {
            $item = $this->item();
            $media = $this->transcript($item, "interview.{$extension}", 'Original document', $mime, $extension);
            $media->update(['transcript_text' => 'Complete text from the document']);
            $presentation = OralHistory::forItem($item->fresh())['transcript'];
            $this->assertSame('Complete text from the document', $presentation['text']);
            $this->assertSame([], $presentation['segments']);
            $this->assertSame(route('transcripts.download', $media), $presentation['download_url']);
            $this->get($presentation['download_url'])->assertOk()->assertDownload("interview.{$extension}");
        }
    }

    public function test_playback_proxies_an_authorized_object_storage_range(): void
    {
        $item = $this->item();
        $recording = $this->recording($item, 'remote.mp3');
        Storage::disk('public')->delete($recording->path);
        config(['media.disk' => 'archives']);
        $disk = Mockery::mock(AwsS3V3Adapter::class);
        $disk->expects('exists')->with($recording->path)->andReturnTrue();
        $disk->expects('path')->with($recording->path)->andReturn('prefix/'.$recording->path);
        $disk->expects('getConfig')->andReturn(['bucket' => 'private-bucket']);
        $client = Mockery::mock();
        $client->expects('getObject')->with([
            'Bucket' => 'private-bucket', 'Key' => 'prefix/'.$recording->path,
            'Range' => 'bytes=4-8', '@http' => ['stream' => true],
        ])->andReturn(['Body' => Utils::streamFor('bytes'), 'ContentRange' => 'bytes 4-8/15', 'ContentLength' => 5]);
        $disk->expects('getClient')->andReturn($client);
        Storage::set('archives', $disk);

        $url = OralHistory::forItem($item)['recordings'][0]['playback_url'];
        $response = $this->get($url, ['Range' => 'bytes=4-8'])
            ->assertStatus(206)->assertHeader('Content-Range', 'bytes 4-8/15');
        $this->assertSame('bytes', $response->streamedContent());
    }

    private function item(): Item
    {
        return Item::create([
            'title' => 'Interview', 'slug' => fake()->uuid(), 'item_type' => 'audio',
            'status' => 'published', 'visibility' => 'public',
        ]);
    }

    private function recording(Item $item, string $filename): Media
    {
        $path = "items/{$item->id}/{$filename}";
        Storage::disk('public')->put($path, 'recording bytes');

        return $item->media()->create([
            'filename' => $filename, 'path' => $path, 'mime_type' => 'audio/mpeg',
            'size' => 15, 'is_transcript' => false, 'duration_seconds' => 5.0,
            'sort_order' => $item->media()->count(),
        ]);
    }

    private function transcript(Item $item, string $filename, string $contents, string $mime, ?string $format = null): Media
    {
        $path = "items/{$item->id}/{$filename}";
        Storage::disk('transcripts')->put($path, $contents);
        $media = $item->media()->create([
            'filename' => $filename, 'path' => $path, 'mime_type' => $mime, 'size' => strlen($contents),
            'is_transcript' => true, 'format' => $format ?? pathinfo($filename, PATHINFO_EXTENSION), 'sort_order' => 999,
        ]);
        $item->update(['transcript_id' => $media->id]);

        return $media;
    }

    private function upload(Item $item, Media $recording, string $contents = self::VTT)
    {
        return $this->post(route('items.chapters.store', $item), [
            'recording_id' => $recording->id,
            'chapter_index' => UploadedFile::fake()->createWithContent('draft.vtt.txt', $contents),
        ]);
    }
}
