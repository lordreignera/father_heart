<x-admin-layout title="Recipients">
    <div class="admin-content">
        <div class="admin-page-heading"><div><h1>Recipients</h1><p>Find a recipient, see their distribution event and open their assessment.</p></div>@can('route-admin-people-store')<button class="admin-primary-link" type="button" data-dialog-open="#person-create-dialog">Add recipient</button>@endcan</div>
        @if(session('status')) <p class="admin-notice" role="status">{{ session('status') }}</p> @endif
        @if($errors->has('person')) <p class="admin-error" role="alert">{{ $errors->first('person') }}</p> @endif
        @if($errors->hasAny(['q', 'date_from', 'date_to', 'event_id', 'district'])) <div class="admin-error" role="alert">{{ $errors->first() }}</div> @endif
        @if(request()->filled('district'))<p class="admin-notice">Recipients in {{ request('district') }} <a href="{{ route('admin.distributions.index', ['district' => request('district')]) }}">Back to distributions</a></p>@endif
        @if(request()->filled('event_id'))<p class="admin-notice">Recipients at {{ $events->firstWhere('id', (int) request('event_id'))?->name ?: 'this distribution' }} @can('route-admin-distributions-show')<a href="{{ route('admin.distributions.show', request('event_id')) }}">Open distribution</a>@endcan</p>@endif
        <form method="GET" action="{{ route('admin.people.index') }}" class="admin-filter admin-people-filter" role="search">
            @if(request()->filled('district'))<input type="hidden" name="district" value="{{ request('district') }}">@endif
            <label for="people-search">Search recipients across all pages<input id="people-search" type="search" name="q" value="{{ request('q') }}" maxlength="180" placeholder="Name, phone or recipient number"></label>
            <label for="people-event">Distribution event<select id="people-event" name="event_id"><option value="">All events</option>@foreach($events as $event)<option value="{{ $event->id }}" @selected((string) request('event_id') === (string) $event->id)>{{ $event->name }}</option>@endforeach</select></label>
            <details class="admin-filter-extra" @if(request()->filled('date_from') || request()->filled('date_to')) open @endif><summary>Registration dates</summary><div class="admin-filter-extra-fields"><label for="people-date-from">From<input id="people-date-from" type="date" name="date_from" value="{{ request('date_from') }}"></label><label for="people-date-to">To<input id="people-date-to" type="date" name="date_to" value="{{ request('date_to') }}"></label></div></details>
            <button type="submit">Search</button>
            @if(request()->hasAny(['q', 'event_id', 'date_from', 'date_to', 'district']))<a class="admin-filter-reset" href="{{ route('admin.people.index') }}">Clear</a>@endif
            @can('route-admin-people-export')<button class="admin-filter-export" type="submit" formaction="{{ route('admin.people.export') }}">Export CSV</button>@endcan
        </form>
        @if(request()->filled('q'))<p class="admin-help" role="status">{{ $people->total() }} {{ $people->total() === 1 ? 'recipient' : 'recipients' }} found for “{{ request('q') }}”. @if(request()->filled('district') || request()->filled('event_id') || request()->filled('date_from') || request()->filled('date_to')) Other selected filters also apply. <a href="{{ route('admin.people.index', ['q' => request('q')]) }}">Search all recipients</a>. @endif</p>@endif
        <div class="admin-table-wrap"><table class="admin-table admin-people-table" data-table-tools="off"><thead><tr><th>No.</th><th>Name</th><th>Phone</th><th>District</th><th>Distribution event</th><th>Cause of disability</th><th>Story rating</th><th>Assessment</th><th>Actions</th></tr></thead><tbody>
            @forelse($people as $person)
                @php($linkedEvents = $person->distributionEvents->sortByDesc('event_date'))
                @if($person->latestAssessment?->distributionEvent && ! $linkedEvents->contains('id', $person->latestAssessment->distribution_event_id))
                    @php($linkedEvents->push($person->latestAssessment->distributionEvent))
                @endif
                @php($shownEvent = request()->filled('event_id') ? ($linkedEvents->firstWhere('id', (int) request('event_id')) ?: $events->firstWhere('id', (int) request('event_id'))) : $linkedEvents->first())
                <tr>
                    <td data-label="No.">#{{ $person->id }}</td>
                    <td data-label="Name"><strong>{{ $person->full_name }}</strong>@if($person->has_legacy_assessment)<small class="admin-muted admin-record-note">Historical — date unknown</small>@endif @can('route-admin-assessments-show')@if($person->pendingLegacyAssessment)<small class="admin-record-note">Old data needs verification</small>@elseif($person->has_legacy_assessment)<small class="admin-record-note">Old data verified</small>@endif @endcan</td>
                    <td data-label="Phone">{{ $person->phone ?: '—' }}</td>
                    <td data-label="District">{{ $shownEvent?->district?->name ?: $person->latestAssessment?->district?->name ?: 'Not recorded' }}</td>
                    <td data-label="Distribution event">@if($shownEvent)@can('route-admin-people-index')<a href="{{ route('admin.people.index', ['event_id' => $shownEvent->id]) }}">{{ $shownEvent->name }}</a>@else{{ $shownEvent->name }}@endcan @else Not linked @endif @if($linkedEvents->count() > 1)<details class="admin-event-more"><summary>+{{ $linkedEvents->count() - 1 }} more</summary>@foreach($linkedEvents->where('id', '!=', $shownEvent?->id) as $otherEvent)<a href="{{ route('admin.people.index', ['event_id' => $otherEvent->id]) }}">{{ $otherEvent->name }}</a>@endforeach</details>@endif</td>
                    <td data-label="Cause of disability">@can('route-admin-assessments-show'){{ \Illuminate\Support\Str::limit($person->latestAssessment?->cause_description ?: 'Not recorded', 80) }}@else Restricted @endcan</td>
                    <td data-label="Story rating">@can('route-admin-assessments-show')@if($person->latestRatedAssessment)<span class="admin-rated-badge">★ {{ $person->latestRatedAssessment->story_rating }}/5 · Rated</span>@if($person->latestRatedAssessment->id !== $person->latestAssessment?->id)<small class="admin-record-note">Earlier assessment</small>@endif @else<span class="admin-muted">Not rated</span>@endif @else Restricted @endcan</td>
                    <td data-label="Assessment">{{ $person->assessments_count === 0 ? 'Not yet assessed' : $person->assessments_count.' recorded' }}</td>
                    <td data-label="Actions"><div class="admin-person-actions">
                        @if($person->assessments_count === 0)
                            @can('route-admin-assessments-create')<a class="admin-person-action admin-person-action-assess" href="{{ route('admin.assessments.create', ['person_id' => $person->id] + (request()->filled('event_id') ? ['event_id' => request('event_id')] : [])) }}">Add assessment</a>@endcan
                        @else
                            @can('route-admin-people-show')<a class="admin-person-action admin-person-action-assess" href="{{ route('admin.people.show', $person) }}">Open record</a>@endcan
                            @can('route-admin-assessments-create')<a class="admin-person-action admin-person-action-view" href="{{ route('admin.assessments.create', ['person_id' => $person->id] + (request()->filled('event_id') ? ['event_id' => request('event_id')] : [])) }}">Follow up</a>@endcan
                        @endif
                        <button class="admin-person-action admin-person-action-view" type="button" data-dialog-open="#person-view-{{ $person->id }}">View</button>
                        @if($person->pendingLegacyAssessment)@can('route-admin-assessments-show')@can('route-admin-assessments-verify-historical')<a class="admin-person-action admin-person-action-view" href="{{ route('admin.assessments.show', $person->pendingLegacyAssessment) }}#historical-verification">Verify old data</a>@endcan @endcan @endif
                        @can('route-admin-people-update')<button class="admin-person-action admin-person-action-edit" type="button" data-dialog-open="#person-edit-{{ $person->id }}">Edit</button>@endcan
                        @can('route-admin-people-destroy')<button class="admin-person-action admin-person-action-delete" type="button" data-dialog-open="#person-delete-{{ $person->id }}">Delete</button>@endcan
                    </div></td>
                </tr>
            @empty <tr><td colspan="9">No recipients found.</td></tr> @endforelse
        </tbody></table></div><div class="admin-pagination">{{ $people->links() }}</div>
        @can('route-admin-people-store')@include('admin.people._modal-form', ['person' => $newPerson, 'modalId' => 'person-create-dialog', 'creating' => true])@endcan
        @foreach($people as $person)
            @can('route-admin-people-update')@include('admin.people._modal-form', ['person' => $person, 'modalId' => 'person-edit-'.$person->id])@endcan
            @include('admin.people._record-modals', ['person' => $person, 'legacyPhotos' => $legacyPhotos])
        @endforeach
    </div>
</x-admin-layout>
