# Chapter indexes

Chapter indexes attach to individual audio or video recordings. An item with multiple recordings can have one active index per recording. Use **Edit Item → Media & Transcripts → Chapter Indexes** to upload, preview, replace, download, or remove an index. Each recording is shown with its filename and media ID.

Chapter uploads use the private transcript disk and preserve the file bytes. Larchive validates the new file before activating it. When an index is replaced or removed, its original file stays in private storage for archival recovery. The item’s transcript association, existing extracted text, recording and transcript files, and item keywords are independent of these operations.

## File format for collaborators

Use UTF-8 WebVTT with one cue per chapter. Prefer a `.vtt` filename. Larchive also accepts the same contents in a `.vtt.txt` export when uploaded as a chapter index. The upload limit is 1 MiB.

```vtt
WEBVTT Interview chapter index

chapter-1
00:00:01.000 --> 00:02:31.250
Childhood faith and community
Keywords: Childhood memories, Family, Faith
Keywords New: Community history

00:02:31.250 --> 00:04:47.000
Learning the prayer
```

- Leave a blank line after the header and between cues. LF and CRLF line endings are accepted, with an optional UTF-8 byte order mark. WebVTT `NOTE` blocks are accepted.
- The cue identifier is optional. Use `HH:MM:SS.mmm` or `MM:SS.mmm` for the start and end. Put the title on the first line after the timing.
- Use comma-separated values on optional `Keywords:` and `Keywords New:` lines. Leave a field blank or omit it when there are no values. Larchive stores the two lists separately as descriptive metadata.
- Use chronological start times and an end later than the start. Gaps are allowed. When a recording has a cached duration, each chapter must fit within that duration. Larchive keeps the submitted boundaries.
- Supply one file per recording. Verify that the duration and timeline come from the exact recording version the index describes.

## For theme developers

Call `App\Support\OralHistory::forItem($item)` from an item view to get the current visitor’s authorized presentation data. Call it per request and apply the site's private caching rules to any rendered view containing restricted material. The existing transcript source classes, API contract, and media relation are still available.

```blade
@php($history = \App\Support\OralHistory::forItem($item))

@foreach($history['recordings'] as $recording)
    <h2>{{ $recording['media']->filename }}</h2>
    @if(str_starts_with($recording['media']->mime_type, 'video/'))
        <video id="recording-{{ $recording['media']->id }}" controls preload="none" src="{{ $recording['playback_url'] }}"></video>
    @else
        <audio id="recording-{{ $recording['media']->id }}" controls preload="none" src="{{ $recording['playback_url'] }}"></audio>
    @endif

    @if($recording['chapters'])
        <ol>
            @foreach($recording['chapters'] as $chapter)
                <li>
                    <button type="button"
                            data-recording-id="{{ $recording['media']->id }}"
                            data-seek-to="{{ $chapter['start'] }}">
                        {{ $chapter['title'] }}
                    </button>
                </li>
            @endforeach
        </ol>
    @endif
@endforeach

@if($transcript = $history['transcript'])
    @if($transcript['download_url'])
        <a href="{{ $transcript['download_url'] }}">Download original transcript</a>
    @endif
    @if($transcript['text'] !== null)
        <div style="white-space: pre-wrap">{{ $transcript['text'] }}</div>
    @endif
@endif
```

Wire the buttons to the theme’s existing seek handler and select the player by media ID. The playback endpoint rechecks item and media access for each request, including range requests. Local recordings use the existing streaming route. A configured Laravel S3 disk can proxy recordings through the same route when its adapter is installed.

- A recording includes the `media` model, `playback_url`, `duration_seconds` (nullable), and a `chapters` array. Each chapter has `id` (nullable), `start` and `end` in seconds, `title`, `keywords`, and `proposed_keywords`. The enclosing recording is the one to seek. Titles and keywords are untrusted text. Use escaped Blade output or DOM `textContent`.
- The transcript is independent of the recordings. It is `null` when unavailable to the visitor. Otherwise it contains `format`, `text`, `segments`, `ohms_index`, and `download_url`. The text uses the transcript cache when available. For OHMS, a full transcript from the XML or legacy OHMS data takes precedence over automatically cached index excerpts. The existing OHMS index remains available separately. DOC and DOCX can have a download even when cached text has yet to be extracted. The original download requires a signed-in session.
- A denied item returns an empty recording list and a null transcript. A denied recording also hides its chapters. A denied chapter index gives an empty chapter list for its recording. Chapter file downloads are in the administrator workflow.

## Deployment and verification

1. Use the site’s backup procedure for the database and archival storage. Include the private `storage/app/transcripts` disk and its `chapter-indexes` directory once files are uploaded. Keep that disk outside the web root. Provide shared durable storage for multiple application servers.
2. Review `php artisan migrate:status`, then run the additive migration through the site’s deployment process, usually `php artisan migrate --force`. Deploy the code with the migration applied before serving traffic and refresh Laravel’s deployed route and configuration caches. No content backfill or reimport is part of this release.
3. On a staging copy, open an existing item with a transcript and two recordings. In **Media & Transcripts**, attach the collaborator’s VTT to one recording. Preview the titles, timestamps, and both keyword lists. Download the original and compare its checksum to the upload. Confirm the other recording has no chapters and the original transcript and its API response still work.
4. Try a replacement with an end time beyond the recording and confirm a validation message appears and the first index remains active. Try a valid replacement, then remove it. Verify that the item still plays and that the transcript download is unchanged.
5. Repeat the access checks as a signed-out visitor and a non-admin. Verify a recording or transcript with restricted visibility is omitted from the presentation interface and its protected route denies access. Check seeking for representative recordings served by each production storage disk.

## Rollback

Keep the database and private file backups together because active filenames and recording associations are stored in the database. To roll back after uploads, first export or back up active chapter records and original files, then remove the active indexes through the admin interface before reverting the application. Removing an index leaves its private file intact. The schema rollback refuses to remove the column while any active chapter records exist. During recovery, keep private chapter files on protected storage.
