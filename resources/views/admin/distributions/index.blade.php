<x-admin-layout title="Distributions">
    <div class="admin-content">
        <div class="admin-page-heading">
            <div><h1>Distributions</h1><p>Choose a district, then open a distribution to view or add recipients.</p></div>
            <div>@can('route-admin-historical-events')<a class="admin-table-action" href="{{ route('admin.historical.index', 'events') }}">Historical event registry</a>@endcan @can('route-admin-distributions-store')<button class="admin-primary-link" type="button" data-dialog-open="#event-create-dialog">Add distribution</button>@endcan</div>
        </div>
        @if(session('status')) <p class="admin-notice" role="status">{{ session('status') }}</p> @endif
        @if($errors->has('event')) <p class="admin-error" role="alert">{{ $errors->first('event') }}</p> @endif
        @if($errors->has('district')) <p class="admin-error" role="alert">{{ $errors->first('district') }}</p> @endif
        <form class="admin-filter" method="GET" action="{{ route('admin.distributions.index') }}">
            <label for="distribution-district-search">Search by district<input id="distribution-district-search" type="search" name="district" maxlength="120" value="{{ request('district') }}" placeholder="District name"></label>
            <button type="submit">Search</button>
            @if(request()->filled('district'))<a class="admin-filter-reset" href="{{ route('admin.distributions.index') }}">Clear</a>@endif
        </form>
        <p class="admin-help">Showing {{ $districtGroups->count() }} of {{ $districtGroups->total() }} districts, with the most distributions first. Historical district names still need review.</p>
        <div class="admin-district-grid">
            @forelse($districtGroups as $group)
                <section class="admin-district-card">
                    <div class="admin-district-head"><h2>{{ $group['name'] }}</h2><span>{{ count($group['events']) }} {{ count($group['events']) === 1 ? 'distribution' : 'distributions' }}</span></div>
                    <div class="admin-distribution-chip-list">
                        @foreach($group['events'] as $event)
                            <div class="admin-distribution-chip">
                                @can('route-admin-distributions-show')<a class="admin-distribution-chip-name" href="{{ route('admin.distributions.show', $event) }}" title="View recipients at {{ $event->name }}">{{ $event->name }}</a>
                                @elsecan('route-admin-people-index')<a class="admin-distribution-chip-name" href="{{ route('admin.people.index', ['event_id' => $event->id]) }}" title="View recipients at {{ $event->name }}">{{ $event->name }}</a>
                                @else<span class="admin-distribution-chip-name">{{ $event->name }}</span>@endcan
                                @can('route-admin-people-store')@can('route-admin-people-distributions-store')
                                    @can('route-admin-distributions-show')<a class="admin-distribution-chip-add" href="{{ route('admin.distributions.show', [$event, 'add' => 1]) }}" aria-label="Add recipient to {{ $event->name }}" title="Add recipient">+</a>
                                    @elsecan('route-admin-people-index')<a class="admin-distribution-chip-add" href="{{ route('admin.people.index', ['event_id' => $event->id, 'add' => 1]) }}" aria-label="Add recipient to {{ $event->name }}" title="Add recipient">+</a>@endcan
                                @endcan @endcan
                            </div>
                        @endforeach
                    </div>
                    <div class="admin-district-card-actions">
                        @can('route-admin-people-index')<a href="{{ route('admin.people.index', ['district' => $group['name']]) }}"><span>View Recipients</span><span aria-hidden="true">▦</span></a>@endcan
                        @can('route-admin-distributions-store')<button type="button" data-dialog-open="#event-create-dialog" data-district-id="{{ $group['district_id'] }}" data-district-name="{{ $group['name'] }}"><span>Add New Distribution</span><span aria-hidden="true">✚</span></button>@endcan
                    </div>
                </section>
            @empty
                <p class="admin-form-card">No districts with distributions match this search.</p>
            @endforelse
        </div>
        <div class="admin-pagination">{{ $districtGroups->links() }}</div>
        @can('route-admin-distributions-store')@include('admin.distributions._modal-form', ['event' => $newEvent, 'districts' => $districts, 'modalId' => 'event-create-dialog', 'creating' => true])@endcan
        @foreach($visibleEvents as $event)
            @can('route-admin-distributions-update')@include('admin.distributions._modal-form', ['event' => $event, 'districts' => $districts, 'modalId' => 'event-edit-'.$event->id])@endcan
            @include('admin.distributions._record-modals', ['event' => $event])
        @endforeach
    </div>
</x-admin-layout>
