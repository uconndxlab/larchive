<?php

namespace App\Support;

use App\Models\Item;
use App\Models\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ItemWorkspace
{
    public const PER_PAGE = 20;

    public const STATUSES = [
        'draft' => 'Draft', 'in_review' => 'In Review', 'published' => 'Published', 'archived' => 'Archived',
    ];

    public const VISIBILITIES = [
        'public' => 'Public', 'authenticated' => 'Authenticated', 'hidden' => 'Hidden',
    ];

    public const MEDIA_TYPES = [
        'audio' => 'Audio', 'video' => 'Video', 'image' => 'Image', 'document' => 'Document', 'other' => 'Other',
    ];

    public const SORTS = [
        'created_desc' => ['created_at', 'desc', 'Created, newest first'],
        'created_asc' => ['created_at', 'asc', 'Created, oldest first'],
        'updated_desc' => ['updated_at', 'desc', 'Updated, newest first'],
        'updated_asc' => ['updated_at', 'asc', 'Updated, oldest first'],
        'title_asc' => ['title', 'asc', 'Title, A–Z'],
        'title_desc' => ['title', 'desc', 'Title, Z–A'],
    ];

    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['all', ...array_keys(self::STATUSES)])],
            'collection_id' => ['nullable', 'integer', 'min:0'],
            'visibility' => ['nullable', Rule::in(array_keys(self::VISIBILITIES))],
            'item_type' => ['nullable', Rule::in(array_keys(self::MEDIA_TYPES))],
            'transcript' => ['nullable', Rule::in(['yes', 'no'])],
            'chapters' => ['nullable', Rule::in(['yes', 'no'])],
            'sort' => ['nullable', Rule::in(array_keys(self::SORTS))],
            'view' => ['nullable', Rule::in(['table', 'grid'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000000'],
        ];
    }

    public static function returnState(mixed $input): array
    {
        if (! is_array($input)) {
            return [];
        }

        $validator = Validator::make($input, self::rules());

        return $validator->fails() ? [] : self::withoutEmptyValues($validator->validated());
    }

    public static function withoutEmptyValues(array $state): array
    {
        return array_filter($state, fn ($value) => $value !== null && $value !== '');
    }

    public static function matching(array $state): Builder
    {
        $query = Item::query();

        foreach (['status', 'visibility', 'item_type'] as $column) {
            if (isset($state[$column]) && $state[$column] !== 'all') {
                $query->where('items.'.$column, $state[$column]);
            }
        }

        if (isset($state['collection_id'])) {
            if ((int) $state['collection_id'] === 0) {
                $query->whereNull('items.collection_id');
            } else {
                $query->where('items.collection_id', $state['collection_id']);
            }
        }

        if (isset($state['search'])) {
            $pattern = '%'.strtr($state['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $query) use ($pattern) {
                $query->whereRaw("items.title LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("items.slug LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("items.description LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        foreach (['transcript', 'chapters'] as $indicator) {
            if (isset($state[$indicator])) {
                $query->whereExists(self::readiness($indicator), not: $state[$indicator] === 'no');
            }
        }

        return $query;
    }

    public static function listing(array $state): Builder
    {
        $query = self::matching($state)
            ->select(['items.id', 'title', 'collection_id', 'item_type', 'status', 'visibility', 'created_at', 'updated_at'])
            ->addSelect(['workspace_featured_image_id' => self::images()->select('media.id')
                ->whereColumn('media.id', 'items.featured_image_id')->limit(1)])
            ->addSelect(['workspace_image_id' => self::images()->select('media.id')
                ->where('items.item_type', 'image')
                ->orderBy('media.sort_order')->orderBy('media.id')->limit(1)])
            ->with('collection:id,title');

        foreach (['recording', 'transcript', 'chapters'] as $indicator) {
            $exists = self::readiness($indicator);
            $query->selectRaw('EXISTS ('.$exists->toSql().') AS has_'.$indicator, $exists->getBindings());
        }

        [$column, $direction] = self::SORTS[$state['sort'] ?? 'created_desc'];

        return $query->orderBy('items.'.$column, $direction)->orderBy('items.id', $direction);
    }

    private static function readiness(string $indicator): QueryBuilder
    {
        if ($indicator === 'transcript') {
            $media = Media::query()->selectRaw('1')->whereColumn('media.item_id', 'items.id')
                ->withoutChapterIndexes()
                ->where(fn (Builder $query) => $query->where('is_transcript', true)
                    ->orWhereColumn('media.id', 'items.transcript_id'));

            return DB::query()->selectRaw('1')->whereExists($media)
                ->orWhere(fn (QueryBuilder $query) => $query->whereNotNull('items.ohms_json->transcript')
                    ->where('items.ohms_json->transcript', '<>', ''));
        }

        $recording = self::regularMedia()->selectRaw('1')
            ->where(fn (Builder $query) => $query->where('media.mime_type', 'like', 'audio/%')
                ->orWhere('media.mime_type', 'like', 'video/%'));

        if ($indicator === 'chapters') {
            $recording->whereExists(DB::table('media as chapter')->selectRaw('1')
                ->whereColumn('chapter.chapter_recording_id', 'media.id')
                ->whereColumn('chapter.item_id', 'items.id'));
        }

        return $recording->toBase();
    }

    private static function images(): Builder
    {
        return self::regularMedia()->whereIn('media.mime_type', [
            'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/bmp',
        ]);
    }

    private static function regularMedia(): Builder
    {
        return Media::query()->regularMedia()
            ->whereColumn('media.item_id', 'items.id')
            ->whereNotIn('media.id', Item::withTrashed()->select('transcript_id')->whereNotNull('transcript_id'));
    }
}
