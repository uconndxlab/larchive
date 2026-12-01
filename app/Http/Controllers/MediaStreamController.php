<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Services\TranscriptStorage;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class MediaStreamController extends Controller
{
    /**
     * Stream a media file with HTTP range request support for seekable audio/video.
     */
    public function stream(Request $request, Media $media)
    {
        abort_if($media->isChapterIndex() || ! $media->item, 404);
        Gate::authorize('view', $media->item);
        abort_unless($media->isVisibleTo($request->user()), 403);

        // Check if file exists
        $path = $media->path;
        
        // Strip 'public/' prefix if present (paths stored as 'public/items/...')
        $path = preg_replace('#^public/#', '', $path);
        
        $isTranscript = TranscriptStorage::isTranscript($media);
        if ($isTranscript) {
            abort_unless($request->user(), 401);
        }
        $disk = $isTranscript ? TranscriptStorage::diskFor($path) : Storage::disk('public');
        if (! $isTranscript && ! $disk->exists($path) && config('media.disk', 'public') !== 'public') {
            $disk = Storage::disk(config('media.disk'));
            $path = $media->path;
        }

        if (!$disk->exists($path)) {
            abort(404, 'Media file not found');
        }

        if ($disk instanceof AwsS3V3Adapter) {
            return $this->streamObject($request, $disk, $path, $media);
        }

        $fullPath = $disk->path($path);
        $fileSize = $disk->size($path);
        $mimeType = $media->mime_type;

        // Get range header
        $range = $request->header('Range');

        if (!$range) {
            // No range requested, send entire file
            return response()->file($fullPath, [
                'Content-Type' => $mimeType,
                'Accept-Ranges' => 'bytes',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        // Parse range header (e.g., "bytes=0-1024")
        preg_match('/bytes=(\d+)-(\d+)?/', $range, $matches);
        $start = (int) $matches[1];
        $end = isset($matches[2]) && $matches[2] !== '' ? (int) $matches[2] : $fileSize - 1;

        // Validate range
        if ($start > $end || $start >= $fileSize) {
            return response('Invalid range', 416)->header('Content-Range', "bytes */{$fileSize}");
        }

        // Calculate length
        $length = $end - $start + 1;

        // Stream the partial content
        return response()->stream(function () use ($fullPath, $start, $length) {
            $stream = fopen($fullPath, 'rb');
            fseek($stream, $start);
            $buffer = 8192; // 8KB chunks
            $remaining = $length;

            while (!feof($stream) && $remaining > 0) {
                $chunkSize = min($buffer, $remaining);
                echo fread($stream, $chunkSize);
                $remaining -= $chunkSize;
                flush();
            }

            fclose($stream);
        }, 206, [
            'Content-Type' => $mimeType,
            'Content-Length' => $length,
            'Content-Range' => "bytes {$start}-{$end}/{$fileSize}",
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function streamObject(Request $request, AwsS3V3Adapter $disk, string $path, Media $media)
    {
        $range = $request->header('Range');
        $parameters = ['Bucket' => $disk->getConfig()['bucket'], 'Key' => $disk->path($path)];
        $headers = [
            'Content-Type' => $media->mime_type,
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'private, no-store',
        ];
        abort_if($range && ! preg_match('/\Abytes=(?:[0-9]+-[0-9]*|-[0-9]+)\z/', $range), 416);
        if ($range) {
            $parameters['Range'] = $range;
        }

        $client = $disk->getClient();
        $head = $request->isMethod('HEAD');
        try {
            $object = $head
                ? $client->headObject($parameters)
                : $client->getObject($parameters + ['@http' => ['stream' => true]]);
        } catch (\Aws\S3\Exception\S3Exception $exception) {
            if ($exception->getStatusCode() === 416) {
                return response('', 416, $headers + ['Content-Range' => 'bytes */'.$disk->size($path)]);
            }

            throw $exception;
        }

        $headers['Content-Length'] = $object['ContentLength'];
        $contentRange = $object['ContentRange'] ?? null;
        if ($contentRange) {
            $headers['Content-Range'] = $contentRange;
        }
        $status = $contentRange ? 206 : 200;
        if ($head) {
            return response('', $status, $headers);
        }

        return response()->stream(function () use ($object) {
            $body = $object['Body'];
            try {
                while (! $body->eof() && ($chunk = $body->read(65536)) !== '') {
                    echo $chunk;
                }
            } finally {
                $body->close();
            }
        }, $status, $headers);
    }

    /**
     * Serve a VTT file with proper UTF-8 headers.
     */
    public function serveVtt(string $path)
    {
        // Sanitize the path
        $path = ltrim($path, '/');

        $media = Media::query()
            ->where(function ($query) use ($path) {
                $query->where('path', $path)
                    ->orWhere('path', 'public/' . $path);
            })
            ->first();

        if ($media && ! $media->isChapterIndex() && $media->item) {
            Gate::authorize('view', $media->item);
            abort_unless($media->isVisibleTo(request()->user()), 403);
        } else {
            abort(404, 'VTT file not found');
        }
        
        $disk = TranscriptStorage::diskFor($path);
        
        if (!$disk->exists($path)) {
            abort(404, 'VTT file not found');
        }

        $content = $disk->get($path);
        
        return response($content)
            ->header('Content-Type', 'text/vtt; charset=UTF-8')
            ->header('Content-Disposition', 'inline; filename="' . basename($path) . '"')
            ->header('Cache-Control', 'private, no-store');
    }
}
