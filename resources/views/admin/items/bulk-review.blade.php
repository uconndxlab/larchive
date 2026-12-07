@extends('admin.layouts.app')

@section('content')
<div class="row">
    <div class="col-lg-8 col-xl-7">
        <h1 class="h3 mb-3">Review bulk change</h1>

        <section class="card mb-3" aria-labelledby="bulk-intent">
            <div class="card-body">
                <h2 class="h5" id="bulk-intent">{{ $intent }}</h2>
                <p class="text-body-secondary">
                    {{ number_format($counts['selected']) }}
                    {{ Str::plural('item', $counts['selected']) }}
                    {{ $selection === 'matching' ? 'matching the workspace filters' : 'selected on the current page' }}.
                </p>

                <dl class="row mb-0">
                    <dt class="col-8">Will be updated</dt>
                    <dd class="col-4">{{ number_format($counts['change']) }}</dd>
                    @if($counts['unchanged'])
                        <dt class="col-8">Already have this setting</dt>
                        <dd class="col-4">{{ number_format($counts['unchanged']) }}</dd>
                    @endif
                    @if($counts['denied'])
                        <dt class="col-8">Skipped due to permissions</dt>
                        <dd class="col-4">{{ number_format($counts['denied']) }}</dd>
                    @endif
                </dl>
            </div>
        </section>

        <div class="d-flex flex-wrap gap-2">
            @if($counts['change'])
                <form method="POST" action="{{ route('admin.items.workspace.bulk.apply') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <button class="btn btn-primary" type="submit">
                        Confirm change for {{ number_format($counts['change']) }} {{ Str::plural('item', $counts['change']) }}
                    </button>
                </form>
            @endif
            <a class="btn btn-outline-secondary" href="{{ route('admin.items.workspace', $workspace) }}">
                {{ $counts['change'] ? 'Cancel' : 'Back to Items Workspace' }}
            </a>
        </div>
    </div>
</div>
@endsection
