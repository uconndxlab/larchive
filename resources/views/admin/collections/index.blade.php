@extends('admin.layouts.app')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <h1 class="h3 mb-0">Collections</h1>
    <a href="{{ route('collections.create') }}" class="btn btn-primary">Create collection</a>
</div>

<form method="GET" action="{{ route('admin.collections.index') }}" class="mb-4" role="search">
    <label for="collection-search" class="form-label">Search by collection title</label>
    <div class="input-group">
        <input type="search" name="search" id="collection-search" class="form-control" value="{{ $search }}" maxlength="255">
        <button type="submit" class="btn btn-outline-secondary">Search</button>
    </div>
</form>

<div class="table-responsive">
    <table class="table align-middle">
        <thead>
            <tr>
                <th scope="col">Collection</th>
                <th scope="col">Status</th>
                <th scope="col">Visibility</th>
                <th scope="col" class="text-end">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($collections as $collection)
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-3">
                            @if($collection->cover_image)
                                <img src="{{ route('collections.cover', $collection) }}" class="rounded object-fit-cover" width="56" height="56" alt="" loading="lazy">
                            @endif
                            <div>
                                <a href="{{ route('collections.edit', $collection) }}" class="fw-medium">{{ $collection->title }}</a>
                                @if($collection->description)
                                    <p class="small text-body-secondary mb-0">{{ Str::limit($collection->description, 140) }}</p>
                                @endif
                            </div>
                        </div>
                    </td>
                    <td>{{ Str::headline($collection->status) }}</td>
                    <td>{{ Str::headline($collection->visibility) }}</td>
                    <td class="text-end">
                        <a href="{{ route('collections.show', $collection) }}" class="btn btn-sm btn-outline-secondary" aria-label="View {{ $collection->title }}">View</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-body-secondary">No collections found.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

{{ $collections->links('pagination::bootstrap-5') }}
@endsection
