<?php

namespace App\Http\Controllers;

use App\Models\Collection;
use App\Http\Controllers\Concerns\SyncsTerms;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class CollectionController extends Controller
{
    use AuthorizesRequests, SyncsTerms;
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $user = Auth::user();
        $query = Collection::visibleTo($user);

        // Keep unpublished collections out of public browsing, while allowing
        // administrators to manage and review every collection state.
        if (!$user || !$user->isAdmin()) {
            $query->published();
        }

        if (request('search')) {
            $query->where('title', 'like', '%' . request('search') . '%');
        }

        $collections = $query->latest()->paginate(20);

        // Return partial for HTMX requests
        if (request()->header('HX-Request')) {
            return view('collections._table', compact('collections'));
        }

        return view('collections.index', compact('collections'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $this->authorize('create', Collection::class);
        
        return view('collections.create');
    }

    public function manage(Request $request)
    {
        $this->authorize('viewAny', Collection::class);

        $search = $request->validate(['search' => 'nullable|string|max:255'])['search'] ?? null;
        $collections = Collection::query()
            ->when($search !== null, fn ($query) => $query->where('title', 'like', '%'.$search.'%'))
            ->orderBy('title')->orderBy('id')->paginate(20)->withQueryString();

        return view('admin.collections.index', compact('collections', 'search'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->authorize('create', Collection::class);
        
        $this->saveCollection($request, new Collection);

        return redirect()->route('admin.collections.index')
            ->with('success', 'Collection created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Collection $collection)
    {
        $this->authorize('view', $collection);
        
        $user = Auth::user();

        // Public visitors only receive published items. Administrators have
        // already passed the collection policy above and can review drafts.
        $collection->load(['items' => function ($query) use ($user) {
            $query->visibleTo($user);

            if (!$user || !$user->isAdmin()) {
                $query->published();
            }
        }]);
        return view('collections.show', compact('collection'));
    }

    public function cover(Collection $collection)
    {
        $this->authorize('view', $collection);

        $disk = Storage::disk('local');
        abort_unless($collection->cover_image && $disk->exists($collection->cover_image), 404);

        return $disk->response($collection->cover_image, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Collection $collection)
    {
        $this->authorize('update', $collection);
        
        $collection->load(['creator', 'updater']);
        return view('collections.edit', compact('collection'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Collection $collection)
    {
        $this->authorize('update', $collection);
        
        $this->saveCollection($request, $collection);

        return redirect()->route('admin.collections.index')
            ->with('success', 'Collection updated successfully.');
    }

    private function saveCollection(Request $request, Collection $collection): void
    {
        if (! $request->filled('slug') && is_string($request->input('title'))) {
            $request->merge(['slug' => Str::slug(Str::limit($request->input('title'), 255, ''))]);
        }

        $slugRule = Rule::unique('collections', 'slug');
        if ($collection->exists) {
            $slugRule->ignore($collection);
        }
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'slug' => ['required', 'string', 'max:255', $slugRule],
            'description' => 'nullable|string',
            'visibility' => 'required|in:public,authenticated,hidden',
            'status' => 'required|in:draft,in_review,published,archived',
            'cover_image' => 'nullable|image|max:2048',
            'remove_cover_image' => 'sometimes|boolean',
        ]);

        $newCover = null;
        if ($request->hasFile('cover_image')) {
            $newCover = $request->file('cover_image')->store('collection-covers', 'local');
            if ($newCover === false) {
                throw ValidationException::withMessages(['cover_image' => 'The cover image could not be saved.']);
            }
        }

        $attributes = Arr::except($validated, ['cover_image', 'remove_cover_image']);
        try {
            $oldCover = DB::transaction(function () use ($collection, $attributes, $newCover, $request) {
                if ($collection->exists) {
                    $collection = Collection::query()->lockForUpdate()->findOrFail($collection->id);
                }
                $previousCover = $collection->cover_image;
                $attributes['published_at'] = $attributes['status'] === 'published'
                    ? ($collection->status === 'published' ? $collection->published_at : now())
                    : null;
                if ($newCover !== null || $request->boolean('remove_cover_image')) {
                    $attributes['cover_image'] = $newCover;
                }
                $collection->fill($attributes)->save();
                $this->syncTerms($collection, $request);

                return $previousCover !== $collection->cover_image ? $previousCover : null;
            });
        } catch (Throwable $exception) {
            if ($newCover !== null) {
                Storage::disk('local')->delete($newCover);
            }
            throw $exception;
        }

        if ($oldCover !== null) {
            Storage::disk('local')->delete($oldCover);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Collection $collection)
    {
        $this->authorize('delete', $collection);
        
        $collection->delete();

        return redirect()->route('admin.collections.index')
            ->with('success', 'Collection deleted successfully.');
    }
}
