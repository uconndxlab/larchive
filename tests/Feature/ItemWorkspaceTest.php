<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\Item;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ItemWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_combines_search_and_filters_and_reports_readiness_from_existing_media(): void
    {
        Queue::fake();
        $this->signIn();
        $collection = $this->collection('Fieldwork');
        $interview = $this->item('Harbor interview', [
            'description' => 'Harbor logistics in winter',
            'collection_id' => $collection->id,
            'item_type' => 'audio',
            'visibility' => 'hidden',
            'status' => 'in_review',
        ]);
        $recording = $this->media($interview, 'audio/mpeg');
        $this->media($interview, 'text/vtt', ['chapter_recording_id' => $recording->id]);
        $legacyTranscript = $this->media($interview, 'text/plain', ['transcript_text' => 'PRIVATE TEXT']);
        $interview->update([
            'transcript_id' => $legacyTranscript->id,
            'featured_image_id' => $this->media($interview, 'image/png')->id,
        ]);
        $this->item('Unassigned interview', ['item_type' => 'audio']);
        $this->item('Unprocessed interview', [
            'description' => 'Harbor logistics in winter',
            'collection_id' => $collection->id,
            'item_type' => 'audio',
            'visibility' => 'hidden',
            'status' => 'in_review',
        ]);

        $this->get(route('admin.items.workspace', [
            'search' => 'logistics', 'collection_id' => $collection->id, 'status' => 'in_review',
            'visibility' => 'hidden', 'item_type' => 'audio', 'transcript' => 'yes', 'chapters' => 'yes',
        ]))->assertOk()->assertSee('All Items')->assertSee('Harbor interview')
            ->assertSee('Recording available')->assertSee('Transcript available')
            ->assertSee('Chapter index available')->assertSee('Thumbnail available')
            ->assertDontSee('Unprocessed interview')->assertDontSee('Unassigned interview')
            ->assertDontSee('PRIVATE TEXT');

        $this->get(route('admin.items.workspace', ['collection_id' => 0, 'transcript' => 'no', 'chapters' => 'no']))
            ->assertOk()->assertSee('Unassigned interview')->assertSee('Recording missing')
            ->assertSee('Transcript missing')->assertSee('Chapter index missing')->assertDontSee('Harbor interview');
    }

    public function test_it_recognizes_legacy_ohms_and_does_not_count_transcripts_as_recordings(): void
    {
        Queue::fake();
        $this->signIn();
        $legacy = $this->item('Legacy interview', [
            'item_type' => 'audio',
            'ohms_json' => ['transcript' => 'Legacy transcript text'],
        ]);
        $link = $this->item('Linked transcript');
        $link->update(['transcript_id' => $this->media($link, 'audio/mpeg')->id]);
        $flagged = $this->item('Flagged transcript');
        $this->media($flagged, 'text/plain', ['is_transcript' => true]);
        $this->item('No transcript', ['ohms_json' => ['segments' => []]]);

        $response = $this->get(route('admin.items.workspace', ['transcript' => 'yes']))
            ->assertOk()->assertSee($legacy->title)->assertSee($link->title)->assertSee($flagged->title)
            ->assertDontSee('No transcript')->assertDontSee('Legacy transcript text');

        $response->assertViewHas('items', fn ($items) => $items->total() === 3
            && $items->getCollection()->every(fn (Item $item) => ! $item->has_recording
                && ! array_key_exists('ohms_json', $item->getAttributes())));
    }

    public function test_it_sorts_and_preserves_filters_view_and_page_between_workspace_and_item(): void
    {
        $this->signIn();
        $first = $this->item('Zulu item', ['visibility' => 'hidden', 'created_at' => now()->subDays(4), 'updated_at' => now()]);
        $second = $this->item('Alpha item', ['visibility' => 'hidden', 'created_at' => now()->subDays(2), 'updated_at' => now()->subDay()]);

        $this->get(route('admin.items.workspace', ['sort' => 'created_asc']))
            ->assertOk()->assertSeeInOrder([$first->title, $second->title]);
        $this->get(route('admin.items.workspace', ['sort' => 'updated_asc']))
            ->assertOk()->assertSeeInOrder([$second->title, $first->title]);

        for ($number = 1; $number <= 19; $number++) {
            $this->item(sprintf('Record %02d', $number), ['visibility' => 'hidden']);
        }

        $state = ['search' => 'item', 'visibility' => 'hidden', 'sort' => 'title_asc', 'view' => 'grid'];
        $this->get(route('admin.items.workspace', $state))
            ->assertOk()->assertSeeInOrder([$second->title, $first->title])->assertDontSee('Record 01');

        $state = ['status' => 'all', 'visibility' => 'hidden', 'sort' => 'title_asc', 'view' => 'grid', 'page' => 2];
        $link = route('items.edit', ['item' => $first, 'workspace' => $state]);
        $this->get(route('admin.items.workspace', $state))->assertOk()->assertSee($link)
            ->assertSee('aria-label="Results view"', false)->assertDontSee('workspace-table');
        $this->get($link)->assertOk()->assertSee(route('admin.items.workspace', $state))->assertSee('Back to Workspace');

        $this->put(route('items.update', ['item' => $first, 'workspace' => $state]), [
            'title' => $first->title, 'slug' => $first->slug, 'status' => $first->status,
            'item_type' => $first->item_type, 'visibility' => $first->visibility,
        ])->assertRedirect($link);
        $this->get(route('items.show', ['item' => $first, 'workspace' => $state]))
            ->assertOk()->assertSee(route('admin.items.workspace', $state));
        $this->get(route('admin.items.workspace'))->assertOk()->assertDontSee('workspace-table');

        $this->get(route('items.create', ['workspace' => $state]))
            ->assertOk()->assertSee(route('admin.items.workspace', $state));
        $created = $this->post(route('items.store', ['workspace' => $state]), [
            'title' => 'New item', 'item_type' => 'other', 'status' => 'draft', 'visibility' => 'hidden',
        ]);
        $created->assertRedirect(route('items.edit', [
            'item' => Item::where('slug', 'new-item')->sole(), 'workspace' => $state,
        ]));
    }

    public function test_a_page_selection_requires_review_and_only_changes_selected_items(): void
    {
        $admin = $this->signIn();
        $first = $this->item('Selected', ['visibility' => 'hidden']);
        $second = $this->item('Unselected');

        $this->postJson(route('admin.items.workspace.bulk.apply'), ['token' => str_repeat('a', 40)])
            ->assertRedirect(route('admin.items.workspace'));
        $this->assertSame('draft', $first->fresh()->status);

        $review = $this->review('status', 'published', [$first->id], ['view' => 'table', 'status' => 'draft']);
        $review->assertSee('Change workflow status to Published')->assertSee('Confirm change for 1 item');
        $this->assertNull($first->fresh()->published_at);

        $this->confirm($review->viewData('token'))
            ->assertRedirect(route('admin.items.workspace', ['view' => 'table', 'status' => 'draft']))
            ->assertSessionHas('success', '1 item updated.');

        $first->refresh();
        $this->assertSame('published', $first->status);
        $this->assertNotNull($first->published_at);
        $this->assertSame('hidden', $first->visibility);
        $this->assertSame($admin->id, $first->updated_by);
        $this->assertSame('draft', $second->fresh()->status);
        $this->confirm($review->viewData('token'))->assertSessionHas('error');
    }

    public function test_all_matching_selection_ignores_page_and_changes_access_without_changing_status(): void
    {
        $this->signIn();
        $collection = $this->collection('History');
        for ($number = 1; $number <= 23; $number++) {
            $this->item('History item '.$number, ['collection_id' => $collection->id]);
        }
        $alreadyHidden = $this->item('Already hidden', ['collection_id' => $collection->id, 'visibility' => 'hidden']);
        $outside = $this->item('Outside', ['status' => 'in_review']);

        $review = $this->review('visibility', 'hidden', [], [
            'collection_id' => $collection->id, 'page' => 2, 'view' => 'table',
        ], 'matching');
        $review->assertSee('matching the workspace filters')->assertSee('Confirm change for 23 items')
            ->assertSee('Already have this setting');
        $this->confirm($review->viewData('token'))->assertSessionHas('success', '23 items updated. 1 item already had this setting.');

        $this->assertSame(24, Item::where('collection_id', $collection->id)->where('visibility', 'hidden')->where('status', 'draft')->count());
        $this->assertSame('hidden', $alreadyHidden->fresh()->visibility);
        $this->assertNotSame('hidden', $outside->fresh()->visibility);
        $this->assertSame('in_review', $outside->fresh()->status);
    }

    public function test_archiving_the_last_record_on_a_filtered_page_preserves_the_result_message(): void
    {
        $this->signIn();
        $item = $this->item('Oldest draft');
        for ($number = 1; $number <= 20; $number++) {
            $this->item('Other draft '.$number);
        }

        $state = ['status' => 'draft', 'view' => 'table', 'page' => 2];
        $this->get(route('admin.items.workspace', $state))->assertOk()->assertSee($item->title);
        $review = $this->review('archive', null, [$item->id], $state);
        $this->followingRedirects()->confirm($review->viewData('token'))
            ->assertOk()->assertSee('1 item updated.')->assertDontSee($item->title);
    }

    public function test_collection_assignment_and_archive_preserve_relationships_and_files(): void
    {
        Queue::fake();
        $this->signIn();
        $original = $this->collection('Original');
        $destination = $this->collection('Destination');
        $item = $this->item('Interview', [
            'status' => 'published', 'published_at' => now(), 'visibility' => 'public',
            'collection_id' => $original->id,
        ]);
        $recording = $this->media($item, 'audio/mpeg');

        $review = $this->review('collection', $destination->id, [$item->id]);
        $review->assertSee('Destination');
        $this->confirm($review->viewData('token'))->assertSessionHas('success');
        $this->assertSame($destination->id, $item->fresh()->collection_id);

        $review = $this->review('collection', 0, [$item->id]);
        $this->confirm($review->viewData('token'))->assertSessionHas('success');
        $this->assertNull($item->fresh()->collection_id);

        $review = $this->review('archive', null, [$item->id]);
        $review->assertSee('Archive items')->assertSee('Confirm change for 1 item');
        $this->assertSame('published', $item->fresh()->status);
        $this->confirm($review->viewData('token'))->assertSessionHas('success');
        $this->assertDatabaseHas('items', [
            'id' => $item->id, 'status' => 'archived', 'visibility' => 'public',
            'published_at' => null, 'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('media', ['id' => $recording->id, 'item_id' => $item->id, 'path' => $recording->path]);
    }

    public function test_workspace_routes_require_admin_and_items_are_individually_authorized(): void
    {
        $item = $this->item('Blocked');
        $this->get(route('admin.items.workspace'))->assertRedirect(route('login'));

        $this->signIn('contributor');
        $this->get(route('admin.items.workspace'))->assertForbidden();
        $this->postJson(route('admin.items.workspace.bulk.review'), [])->assertForbidden();
        $this->postJson(route('admin.items.workspace.bulk.apply'), [])->assertForbidden();

        $this->signIn();
        $canPublish = $this->item('Allowed');
        $cannotUpdate = $this->item('Cannot update');
        Gate::before(function (User $user, string $ability, array $arguments) use ($item, $cannotUpdate) {
            $id = ($arguments[0] ?? null) instanceof Item ? $arguments[0]->id : null;

            return match (true) {
                $ability === 'publish' && $id === $item->id => false,
                $ability === 'update' && $id === $cannotUpdate->id => false,
                default => null,
            };
        });

        $review = $this->review('status', 'published', [$item->id, $canPublish->id, $cannotUpdate->id]);
        $review->assertSee('Confirm change for 1 item')->assertSee('Skipped due to permissions');
        $this->confirm($review->viewData('token'))->assertSessionHas('warning', '1 item updated. 2 items skipped due to permissions.');
        $this->assertSame('draft', $item->fresh()->status);
        $this->assertSame('draft', $cannotUpdate->fresh()->status);
        $this->assertSame('published', $canPublish->fresh()->status);
    }

    public function test_invalid_payloads_and_stale_review_are_rejected_without_partial_updates(): void
    {
        $this->signIn();
        $first = $this->item('Original match A');
        $changed = $this->item('Original match B');
        $replacement = $this->item('Replacement');

        $reviewUrl = route('admin.items.workspace.bulk.review');
        $payload = ['action' => 'visibility', 'value' => 'hidden', 'selection' => 'page',
            'ids' => [$first->id], 'workspace' => ['view' => 'table']];
        $this->postJson($reviewUrl, array_replace($payload, ['action' => 'delete']))->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->postJson($reviewUrl, array_replace($payload, ['value' => 'secret']))->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->postJson($reviewUrl, array_replace($payload, ['ids' => []]))->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->postJson($reviewUrl, array_replace($payload, ['ids' => [$first->id, $first->id]]))->assertUnprocessable()->assertJsonValidationErrors('ids.0');
        $this->postJson($reviewUrl, array_replace($payload, ['workspace' => ['sort' => 'bogus']]))->assertUnprocessable()->assertJsonValidationErrors('workspace.sort');
        $this->postJson($reviewUrl, array_replace($payload, ['action' => 'collection', 'value' => 999]))->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->postJson($reviewUrl, array_replace($payload, ['ids' => [999]]))->assertUnprocessable()->assertJsonValidationErrors('selection');

        $review = $this->review('visibility', 'hidden', [], ['search' => 'Original match'], 'matching');
        $changed->update(['title' => 'Moved']);
        $replacement->update(['title' => 'Original match C']);
        $this->confirm($review->viewData('token'))->assertSessionHas('error');
        $this->assertNotSame('hidden', $first->fresh()->visibility);
        $this->assertNotSame('hidden', $replacement->fresh()->visibility);
    }

    private function signIn(string $role = 'admin'): User
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    private function item(string $title, array $attributes = []): Item
    {
        $item = new Item($attributes + [
            'title' => $title, 'slug' => str($title)->slug()->toString(),
            'status' => 'draft', 'visibility' => 'authenticated', 'item_type' => 'other',
        ]);
        $item->forceFill(array_intersect_key($attributes, array_flip(['created_at', 'updated_at'])))->save();

        return $item;
    }

    private function collection(string $title): Collection
    {
        return Collection::create(['title' => $title, 'slug' => str($title)->slug()->toString()]);
    }

    private function media(Item $item, string $mime, array $attributes = []): Media
    {
        return Media::create($attributes + [
            'item_id' => $item->id, 'filename' => 'fixture', 'path' => 'fixtures/'.uniqid(),
            'mime_type' => $mime, 'size' => 10, 'processing_status' => 'ready',
        ]);
    }

    private function review(string $action, mixed $value, array $ids, array $workspace = ['view' => 'table'], string $selection = 'page')
    {
        return $this->post(route('admin.items.workspace.bulk.review'), compact('action', 'value', 'ids', 'workspace', 'selection'))->assertOk();
    }

    private function confirm(string $token)
    {
        return $this->post(route('admin.items.workspace.bulk.apply'), ['token' => $token]);
    }
}
