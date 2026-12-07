<div class="visually-hidden" role="status" data-selection-announcement></div>
<div class="border border-primary-subtle bg-primary-subtle rounded p-2 mb-2" data-bulk-toolbar hidden>
    <form id="workspace-bulk" action="{{ route('admin.items.workspace.bulk.review') }}" method="POST"
        data-matching-count="{{ $items->total() }}">
        @csrf
        @foreach($workspace as $key => $value)
            <input type="hidden" name="workspace[{{ $key }}]" value="{{ $value }}">
        @endforeach
        <input type="hidden" name="selection" value="page">
        <div class="d-flex flex-wrap align-items-end gap-2">
            <div class="me-auto align-self-center">
                <span class="fw-semibold small" data-selection-count></span>
                @if($items->hasPages())
                    <button type="button" class="btn btn-sm btn-link px-1" data-select-matching hidden>
                        Select all {{ number_format($items->total()) }} matching items
                    </button>
                @endif
                <button type="button" class="btn btn-sm btn-link px-1" data-clear-selection>Clear selection</button>
            </div>
            <div>
                <label class="form-label small mb-1" for="bulk-action">Bulk action</label>
                <select id="bulk-action" name="action" class="form-select form-select-sm" required>
                    <option value="">Choose an action</option>
                    <option value="status">Change workflow status</option>
                    <option value="visibility">Change access</option>
                    <option value="collection">Change collection</option>
                    @can('publish', new \App\Models\Item)
                        <option value="archive">Archive items</option>
                    @endcan
                </select>
            </div>

            <div data-action-value="status" hidden>
                <label class="form-label small mb-1" for="bulk-status">New status</label>
                <select id="bulk-status" name="value" class="form-select form-select-sm" disabled required>
                    <option value="">Choose a status</option>
                    @foreach(\App\Support\ItemWorkspace::STATUSES as $value => $label)
                        @if($value !== 'archived')
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div data-action-value="visibility" hidden>
                <label class="form-label small mb-1" for="bulk-visibility">New access</label>
                <select id="bulk-visibility" name="value" class="form-select form-select-sm" disabled required>
                    <option value="">Choose access</option>
                    @foreach(\App\Support\ItemWorkspace::VISIBILITIES as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div data-action-value="collection" hidden>
                <label class="form-label small mb-1" for="bulk-collection">New collection</label>
                <select id="bulk-collection" name="value" class="form-select form-select-sm" disabled required>
                    <option value="">Choose a collection</option>
                    <option value="0">Unassigned</option>
                    @foreach($collections as $collection)
                        <option value="{{ $collection->id }}">{{ $collection->title }}</option>
                    @endforeach
                </select>
            </div>

            <button type="submit" class="btn btn-primary btn-sm">Review change</button>
        </div>
    </form>
</div>
