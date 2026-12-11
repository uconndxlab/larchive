<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CollectionManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_a_collection_and_its_cover(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $this->get(route('admin.collections.index'))->assertOk()->assertSee('Create collection');
        $this->get(route('collections.create'))->assertOk()->assertSee('Short description')->assertSee('Cover image');

        $attributes = [
            'title' => 'Neighborhood Voices',
            'description' => 'Interviews with longtime residents.',
            'status' => 'draft',
            'visibility' => 'public',
        ];
        $this->post(route('collections.store'), $attributes + ['cover_image' => $this->cover()])
            ->assertRedirect(route('admin.collections.index'));

        $collection = Collection::where('slug', 'neighborhood-voices')->sole();
        $original = $collection->cover_image;
        Storage::disk('local')->assertExists($original);
        $this->get(route('admin.collections.index', ['search' => 'Neighborhood']))
            ->assertOk()->assertSee($attributes['description'])->assertSee(route('collections.cover', $collection));
        $this->get(route('collections.edit', $collection))->assertOk()->assertSee('Remove current image');
        $this->get(route('collections.cover', $collection))->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->put(route('collections.update', $collection), $attributes + ['cover_image' => $this->cover()])
            ->assertRedirect(route('admin.collections.index'));
        $replacement = $collection->refresh()->cover_image;
        $this->assertNotSame($original, $replacement);
        Storage::disk('local')->assertMissing($original)->assertExists($replacement);

        $this->put(route('collections.update', $collection), $attributes + ['remove_cover_image' => '1'])
            ->assertRedirect(route('admin.collections.index'));
        $this->assertNull($collection->refresh()->cover_image);
        Storage::disk('local')->assertMissing($replacement);
    }

    public function test_cover_follows_collection_visibility_and_management_requires_an_admin(): void
    {
        Storage::fake('local');
        $path = $this->cover()->store('collection-covers', 'local');
        $collection = Collection::create([
            'title' => 'Neighborhood Voices',
            'slug' => 'neighborhood-voices',
            'status' => 'draft',
            'visibility' => 'public',
            'cover_image' => $path,
        ]);
        $url = route('collections.cover', $collection);

        $this->get(route('admin.collections.index'))->assertRedirect(route('login'));
        $this->get($url)->assertForbidden();
        $collection->update(['status' => 'published', 'visibility' => 'authenticated']);
        $this->get($url)->assertForbidden();
        $collection->update(['visibility' => 'public']);
        $this->get($url)->assertOk();

        $this->actingAs(User::factory()->create(['role' => 'contributor']));
        $this->get(route('admin.collections.index'))->assertForbidden();
        $this->put(route('collections.update', $collection))->assertForbidden();
    }

    private function cover(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('cover.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jD7sAAAAASUVORK5CYII='
        ));
    }
}
