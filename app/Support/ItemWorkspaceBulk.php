<?php

namespace App\Support;

use App\Models\Item;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ItemWorkspaceBulk
{
    public function inspect(array $plan, bool $apply = false): array
    {
        $query = ItemWorkspace::matching($plan['workspace'])
            ->select(['id', 'status', 'visibility', 'collection_id', 'published_at', 'created_by']);

        if ($plan['selection'] === 'page') {
            $query->whereIn('items.id', $plan['ids']);
        }

        if ($apply) {
            $query->lockForUpdate();
        }

        $counts = ['selected' => 0, 'change' => 0, 'unchanged' => 0, 'denied' => 0];
        $hash = hash_init('sha256');

        foreach ($query->lazyById(200, 'items.id', 'id') as $item) {
            $attributes = match ($plan['action']) {
                'status' => $item->statusAttributes($plan['value']),
                'visibility' => ['visibility' => $plan['value']],
                'collection' => ['collection_id' => $plan['value']],
                'archive' => $item->statusAttributes('archived'),
            };

            $allowed = Gate::allows('update', $item)
                && (! $item->requiresPublishPermission($attributes['status'] ?? $item->status)
                    || Gate::allows('publish', $item));
            $item->fill($attributes);
            $result = match (true) {
                ! $allowed => 'denied',
                ! $item->isDirty() => 'unchanged',
                default => 'change',
            };

            $counts['selected']++;
            $counts[$result]++;
            hash_update($hash, json_encode([
                $item->id, $result, $item->getRawOriginal('status'),
                $item->getRawOriginal('visibility'), $item->getRawOriginal('collection_id'),
                $item->getRawOriginal('published_at'),
            ], JSON_THROW_ON_ERROR)."\n");

            if ($apply && $result === 'change' && ! $item->save()) {
                throw new RuntimeException('An item update was cancelled.');
            }
        }

        if ($plan['selection'] === 'page' && $counts['selected'] !== count($plan['ids'])) {
            throw ValidationException::withMessages(['selection' => 'Some selected items are no longer in these results. Select the items again.']);
        }

        return ['counts' => $counts, 'fingerprint' => hash_final($hash)];
    }
}
