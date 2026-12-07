@extends('admin.layouts.app')

@section('main-class', 'container-xxl py-4')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/admin-items-workspace.css') }}">
    <script src="{{ asset('js/admin-items-workspace.js') }}" defer></script>
@endpush

@section('content')
@php
    use App\Support\ItemWorkspace;
    $tabs = ['all' => 'All Items'] + ItemWorkspace::STATUSES;
    $filtersInUse = array_intersect_key($workspace, array_flip(['search', 'collection_id', 'visibility', 'item_type', 'transcript', 'chapters']));
@endphp

<header class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <h1 class="h3 mb-0">Items Workspace</h1>
    @can('create', App\Models\Item::class)
        <a href="{{ route('items.create', ['workspace' => $workspace]) }}" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Create Item
        </a>
    @endcan
</header>

@include('admin.items._errors')

<nav aria-label="Workflow status">
    <ul class="nav nav-tabs workspace-tabs mb-3">
        @foreach($tabs as $value => $label)
            @php($active = $workspace['status'] === $value)
            <li class="nav-item">
                <a @class(['nav-link', 'active' => $active])
                    @if($active) aria-current="page" @endif
                    href="{{ route('admin.items.workspace', array_replace($filters, ['status' => $value])) }}">
                    {{ $label }}
                    <span class="badge rounded-pill text-bg-light ms-1">{{ number_format($value === 'all' ? $statusCounts->sum() : $statusCounts->get($value, 0)) }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</nav>

@include('admin.items._filters')

<section aria-label="Workspace results">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="d-flex flex-wrap align-items-center gap-3">
            @if($items->isNotEmpty())
                <div class="form-check mb-0" data-workspace-js hidden>
                    <input type="checkbox" class="form-check-input" id="select-page" data-select-page>
                    <label class="form-check-label small" for="select-page">Select this page</label>
                </div>
            @endif
            <span class="small text-body-secondary">
                @if($items->isNotEmpty())
                    {{ number_format($items->firstItem()) }}–{{ number_format($items->lastItem()) }} of {{ number_format($items->total()) }} items
                @else
                    0 items
                @endif
            </span>
        </div>

        <nav class="btn-group btn-group-sm" aria-label="Results view">
            @foreach(['table' => ['Table', 'list-ul'], 'grid' => ['Grid', 'grid']] as $value => [$label, $icon])
                @php($active = $workspace['view'] === $value)
                <a @class(['btn btn-outline-secondary', 'active' => $active])
                   @if($active) aria-current="page" @endif
                   href="{{ route('admin.items.workspace', array_replace($workspace, ['view' => $value])) }}">
                    <i class="bi bi-{{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}
                </a>
            @endforeach
        </nav>
    </div>

    @if($items->isEmpty())
        <p class="border rounded bg-body-tertiary text-body-secondary p-3 mb-0">No items match the current filters.</p>
    @else
        @include('admin.items._bulk-toolbar')
        @if($workspace['view'] === 'grid')
            @include('admin.items._grid')
        @else
            @include('admin.items._table')
        @endif

        <div class="d-flex flex-wrap align-items-center gap-3 small text-body-secondary mt-2" aria-label="Content indicator legend">
            @foreach(['mic' => 'Recording', 'file-earmark-text' => 'Transcript', 'list-ol' => 'Chapter index', 'image' => 'Thumbnail'] as $icon => $label)
                <span><i class="bi bi-{{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</span>
            @endforeach
            <span>Slashed icons indicate missing content.</span>
        </div>

        @if($items->hasPages())
            <div class="mt-3 workspace-pagination">
                {{ $items->onEachSide(1)->links('pagination::bootstrap-5') }}
            </div>
        @endif
    @endif
</section>
@endsection
