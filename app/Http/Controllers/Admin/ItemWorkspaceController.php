<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\Item;
use App\Support\ItemWorkspace;
use App\Support\ItemWorkspaceBulk;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ItemWorkspaceController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Item::class);

        $validator = Validator::make($request->query(), ItemWorkspace::rules());
        if ($validator->fails()) {
            return redirect()->route('admin.items.workspace')->withErrors($validator);
        }

        $workspace = ItemWorkspace::withoutEmptyValues($validator->validated());
        if (isset($workspace['view'])) {
            $request->session()->put('items.workspace.view', $workspace['view']);
        }

        $workspace += [
            'view' => $request->session()->get('items.workspace.view', 'table'),
            'status' => 'all',
            'sort' => 'created_desc',
        ];
        $filters = Arr::except($workspace, 'page');
        $items = ItemWorkspace::listing($workspace)->paginate(ItemWorkspace::PER_PAGE)->appends($filters);

        if ($items->currentPage() > $items->lastPage()) {
            $request->session()->reflash();

            return redirect()->route('admin.items.workspace', $filters + ['page' => $items->lastPage()]);
        }

        $statusCounts = ItemWorkspace::matching(Arr::except($filters, 'status'))
            ->selectRaw('items.status, COUNT(*) AS item_count')
            ->groupBy('items.status')->pluck('item_count', 'status');
        $collections = Collection::orderBy('title')->get(['id', 'title']);

        return view('admin.items.workspace', compact('items', 'workspace', 'filters', 'collections', 'statusCounts'));
    }

    public function review(Request $request, ItemWorkspaceBulk $bulk)
    {
        Gate::authorize('viewAny', Item::class);

        $rules = [
            'workspace' => ['required', 'array:'.implode(',', array_keys(ItemWorkspace::rules()))],
            'selection' => ['required', Rule::in(['page', 'matching'])],
            'ids' => ['required_if:selection,page', 'exclude_if:selection,matching', 'array', 'min:1', 'max:'.ItemWorkspace::PER_PAGE],
            'ids.*' => ['integer', 'min:1', 'distinct'],
            'action' => ['required', Rule::in(['status', 'visibility', 'collection', 'archive'])],
        ];
        foreach (ItemWorkspace::rules() as $field => $fieldRules) {
            $rules['workspace.'.$field] = $fieldRules;
        }

        $plan = $request->validate($rules);
        $plan['workspace'] = ItemWorkspace::withoutEmptyValues($plan['workspace']);
        if ($plan['selection'] === 'page') {
            $plan['ids'] = array_map('intval', $plan['ids']);
        }

        switch ($plan['action']) {
            case 'archive':
                $plan['value'] = null;
                $intent = 'Archive items';
                break;
            case 'status':
                $plan['value'] = $request->validate(['value' => ['required', Rule::in(array_keys(ItemWorkspace::STATUSES))]])['value'];
                $intent = 'Change workflow status to '.ItemWorkspace::STATUSES[$plan['value']];
                break;
            case 'visibility':
                $plan['value'] = $request->validate(['value' => ['required', Rule::in(array_keys(ItemWorkspace::VISIBILITIES))]])['value'];
                $intent = 'Change access to '.ItemWorkspace::VISIBILITIES[$plan['value']];
                break;
            case 'collection':
                $value = $request->validate(['value' => ['required', 'integer', 'min:0']])['value'];
                $collection = $this->destinationCollection((int) $value);
                $plan['value'] = $collection?->id;
                $intent = $collection ? 'Assign collection “'.$collection->title.'”' : 'Remove collection assignment';
                break;
        }

        $review = $bulk->inspect($plan);
        $counts = $review['counts'];
        $token = Str::random(40);
        $request->session()->put('items.workspace.bulk', $plan + $review + [
            'token' => $token,
            'actor' => $request->user()->id,
            'expires' => now()->addMinutes(15)->timestamp,
        ]);

        return view('admin.items.bulk-review', [
            'workspace' => $plan['workspace'],
            'selection' => $plan['selection'],
            'intent' => $intent,
            'counts' => $counts,
            'token' => $token,
        ]);
    }

    public function apply(Request $request, ItemWorkspaceBulk $bulk)
    {
        Gate::authorize('viewAny', Item::class);

        $token = $request->validate(['token' => ['required', 'string', 'size:40']])['token'];
        $plan = $request->session()->get('items.workspace.bulk');

        if (! $plan || ! hash_equals($plan['token'], $token) || $plan['actor'] !== $request->user()->id
            || $plan['expires'] <= now()->timestamp || ! $plan['counts']['change']) {
            return redirect()->route('admin.items.workspace')
                ->with('error', 'This review is no longer available. Select the items again.');
        }

        $request->session()->forget('items.workspace.bulk');
        $redirect = redirect()->route('admin.items.workspace', $plan['workspace']);

        try {
            DB::transaction(function () use ($bulk, $plan) {
                if ($plan['action'] === 'collection' && $plan['value'] !== null) {
                    $this->destinationCollection($plan['value'], lock: true);
                }

                $current = $bulk->inspect($plan, apply: true);
                if (! hash_equals($plan['fingerprint'], $current['fingerprint'])) {
                    throw ValidationException::withMessages(['selection' => 'The selection changed after review. Select the items and review the change again.']);
                }
            }, 3);
        } catch (ValidationException $exception) {
            return $redirect->with('error', $exception->validator->errors()->first().' No items were updated.');
        } catch (RuntimeException $exception) {
            report($exception);

            return $redirect->with('error', 'The bulk change could not be saved. No items were updated.');
        }

        $counts = $plan['counts'];
        $message = trans_choice('{1} :count item updated.|[2,*] :count items updated.', $counts['change']);
        if ($counts['unchanged']) {
            $message .= ' '.trans_choice('{1} :count item already had this setting.|[2,*] :count items already had this setting.', $counts['unchanged']);
        }
        if ($counts['denied']) {
            $message .= ' '.trans_choice('{1} :count item skipped due to permissions.|[2,*] :count items skipped due to permissions.', $counts['denied']);
        }

        return $redirect->with($counts['denied'] ? 'warning' : 'success', $message);
    }

    private function destinationCollection(int $id, bool $lock = false): ?Collection
    {
        if ($id === 0) {
            return null;
        }

        $collection = Collection::query()->when($lock, fn ($query) => $query->lockForUpdate())->find($id);
        if (! $collection || Gate::denies('view', $collection)) {
            throw ValidationException::withMessages(['value' => 'The selected collection is unavailable.']);
        }

        return $collection;
    }
}
