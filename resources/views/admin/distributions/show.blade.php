<x-admin-layout :title="$event->name">
    <div class="admin-content">
        <a class="admin-back" href="{{ route('admin.distributions.index') }}">← Distribution events</a>
        @if(session('status')) <p class="admin-notice" role="status">{{ session('status') }}</p> @endif
        @php($oldDistricts = $historicalDistricts[\App\Support\LegacyEventLocations::normalize($event->legacy_table)] ?? [])
        <div class="admin-page-heading admin-event-page-heading">
            <div>
                <p class="admin-eyebrow">Distribution event</p>
                <h1>{{ $event->name }}</h1>
                <div class="admin-event-meta" aria-label="Event details">
                    <span>{{ $event->event_date?->format('d M Y') ?: ($event->legacy_period ? $event->legacy_period.' · old date, unverified' : 'Date not set') }}</span>
                    <span>{{ $event->district?->name ?: ($oldDistricts ? implode(' / ', array_values($oldDistricts)) : 'Location not set') }}{{ $event->subcounty ? ' / '.$event->subcounty->name : '' }}{{ $event->legacy_table ? ' · historical, review' : '' }}</span>
                    <span class="admin-event-status">{{ ucfirst(str_replace('_', ' ', $event->status)) }}</span>
                </div>
            </div>
            <div class="admin-heading-actions">
                @can('route-admin-distributions-edit')<a class="admin-primary-link" href="{{ route('admin.distributions.edit', $event) }}">Edit event</a>@endcan
                @can('route-admin-distributions-destroy')<details class="admin-event-more-actions"><summary>More actions</summary><button class="admin-person-action admin-person-action-delete" type="button" data-dialog-open="#event-delete-{{ $event->id }}">Delete event</button></details>@endcan
            </div>
        </div>
        @if($event->notes)<p class="admin-form-card admin-preserve-lines">{{ $event->notes }}</p>@endif
        @if($recipients)
            <div class="admin-stat-grid admin-event-summary-grid" aria-label="Distribution summary">
                <a class="admin-stat-card admin-event-stat-link {{ ! $filter ? 'is-active' : '' }}" href="{{ route('admin.distributions.show', array_filter(['distribution' => $event->id, 'q' => $search])) }}#event-recipients" @if(! $filter) aria-current="page" @endif><span class="admin-stat-icon" aria-hidden="true">01</span><p>Recipients</p><strong>{{ number_format($recipientTotal) }}</strong><small>{{ auth()->user()->can('route-admin-people-index') ? 'People linked or assessed at this distribution' : 'People assessed at this distribution' }}</small></a>
                @can('route-admin-assessments-show')
                    <section class="admin-stat-card"><span class="admin-stat-icon" aria-hidden="true">02</span><p>Assessments done</p><strong>{{ number_format($assessmentsDoneCount) }}</strong><small>Includes historical records; {{ $event->assessments_count - $assessmentsDoneCount }} draft {{ $event->assessments_count - $assessmentsDoneCount === 1 ? 'assessment' : 'assessments' }} excluded</small></section>
                    <a class="admin-stat-card admin-event-stat-link {{ $filter === 'old_device' ? 'is-active' : '' }}" href="{{ route('admin.distributions.show', array_filter(['distribution' => $event->id, 'q' => $search, 'filter' => 'old_device'])) }}#event-recipients" @if($filter === 'old_device') aria-current="page" @endif><span class="admin-stat-icon" aria-hidden="true">03</span><p>Old device entries · unverified</p><strong>{{ number_format($reportedDeviceCount) }}</strong><small>View recipients with an old device entry. Handover needs review.</small></a>
                    <a class="admin-stat-card admin-event-stat-link {{ $filter === 'follow_up' ? 'is-active' : '' }}" href="{{ route('admin.distributions.show', array_filter(['distribution' => $event->id, 'q' => $search, 'filter' => 'follow_up'])) }}#event-recipients" @if($filter === 'follow_up') aria-current="page" @endif><span class="admin-stat-icon" aria-hidden="true">04</span><p>Follow-up flagged</p><strong>{{ number_format($followUpCount) }}</strong><small>View people flagged in old data, waitlisted, or needing follow-up.</small></a>
                @endcan
            </div>
        @endif

        @can('route-admin-assessments-show')
            @if($pendingHistoricalCount + $verifiedHistoricalCount > 0)
                <section class="admin-event-validation" aria-labelledby="event-validation-title">
                    <div>
                        <h2 id="event-validation-title">Historical data review</h2>
                        <p><strong>{{ number_format($verifiedHistoricalCount) }}</strong> of <strong>{{ number_format($pendingHistoricalCount + $verifiedHistoricalCount) }}</strong> old assessment records validated in this distribution.</p>
                        <small>This review checks the imported records. It does not confirm device handovers, photo identity, or media consent.</small>
                    </div>
                    @if($pendingHistoricalCount > 0)
                        @can('route-admin-distributions-verify-historical')
                            @can('route-admin-assessments-verify-historical')
                                <button class="admin-primary-link" type="button" data-dialog-open="#event-bulk-verification">Validate all {{ number_format($pendingHistoricalCount) }} pending old records</button>
                            @endcan
                        @endcan
                    @else
                        <span class="admin-verified-badge">All old assessment records validated</span>
                    @endif
                </section>
            @endif
        @endcan

        <div class="admin-event-recipient-heading"><div><h2 class="admin-subheading" id="event-recipients">Recipients at this event</h2><p class="admin-help">One row per person combines their assessment and old distribution details. Old device and date entries need review; they do not confirm a handover.</p></div>@can('route-admin-people-store')@can('route-admin-people-distributions-store')<button class="admin-primary-link" type="button" data-dialog-open="#event-recipient-create">Add recipient to this distribution</button>@endcan @endcan</div>
        @if($recipients)
            <form method="GET" action="{{ route('admin.distributions.show', $event) }}" class="admin-filter admin-event-recipient-filter" role="search">@if($filter)<input type="hidden" name="filter" value="{{ $filter }}">@endif<label for="event-recipient-search">Search this distribution<input id="event-recipient-search" type="search" name="q" value="{{ $search }}" maxlength="120" placeholder="Name, phone or recipient number"></label><button type="submit">Search</button>@if($search !== '')<a class="admin-filter-reset" href="{{ route('admin.distributions.show', array_filter(['distribution' => $event->id, 'filter' => $filter])) }}#event-recipients">Clear search</a>@endif</form>
            @if($search !== '' || $filter)<p class="admin-help" role="status">Showing {{ $recipients->total() }} {{ $recipients->total() === 1 ? 'recipient' : 'recipients' }}{{ $filter === 'old_device' ? ' with an old device entry' : ($filter === 'follow_up' ? ' flagged for follow-up' : '') }}{{ $search !== '' ? ' matching “'.$search.'”' : '' }}. @if($filter)<a href="{{ route('admin.distributions.show', array_filter(['distribution' => $event->id, 'q' => $search])) }}#event-recipients">Show all recipients</a>@endif</p>@endif
            <div class="admin-table-wrap"><table class="admin-table admin-people-table admin-event-recipient-table"><thead><tr><th>Recipient</th><th>Location</th><th>Assessment</th>@can('route-admin-assessments-show')<th>Device entry</th><th>Follow-up</th>@endcan<th>Actions</th></tr></thead><tbody>
                @forelse($recipients as $person)
                    @php($record = $eventAssessmentByPerson?->get($person->id))
                    @php($latest = $record['latest'] ?? null)
                    <tr>
                        <td data-label="Recipient"><div class="admin-event-cell"><strong>{{ $person->full_name }}</strong>@can('route-admin-people-index')<small>{{ $person->phone ?: 'Phone not recorded' }}</small>@endcan</div></td>
                        <td data-label="Location"><div class="admin-event-cell"><span>{{ $latest?->district?->name ?: $event->district?->name ?: 'District not recorded' }}</span>@if($latest?->subcounty)<small>{{ $latest->subcounty->name }}</small>@endif</div></td>
                        <td data-label="Assessment"><div class="admin-event-cell"><strong>{{ $person->event_assessments_count }} {{ $person->event_assessments_count === 1 ? 'assessment' : 'assessments' }}</strong>@can('route-admin-assessments-show')<small>{{ $latest ? ucfirst(str_replace('_', ' ', $latest->status)) : 'Awaiting assessment' }}</small>@endcan</div></td>
                        @can('route-admin-assessments-show')
                            <td data-label="Device entry"><div class="admin-event-cell">@if($record['reportedDevice'] ?? null)<strong>{{ $record['reportedDevice'] }}</strong><small>Unverified</small>@elseif($latest?->device_requested)<span>Considered: {{ $latest->device_requested }}</span>@else<span class="admin-muted">Not recorded</span>@endif</div></td>
                            <td data-label="Follow-up"><div class="admin-event-cell">@if($record['followUpReason'] ?? null)<span class="admin-event-followup-badge">{{ $record['followUpReason'] }}</span>@else<span class="admin-muted">No flag recorded</span>@endif</div></td>
                        @endcan
                        <td data-label="Actions"><div class="admin-event-recipient-actions">@can('route-admin-people-index')<button class="admin-person-action admin-person-action-view" type="button" data-dialog-open="#person-view-{{ $person->id }}" data-dialog-tab="overview">Open recipient</button>@endcan @if($latest)@can('route-admin-assessments-show')<button class="admin-person-action admin-person-action-view" type="button" data-dialog-open="#person-view-{{ $person->id }}" data-dialog-tab="assessment">View assessment</button>@endcan @else @can('route-admin-assessments-create')<a href="{{ route('admin.assessments.create', ['person_id' => $person->id, 'event_id' => $event->id]) }}">Add assessment</a>@endcan @endif</div></td>
                    </tr>
                @empty <tr><td colspan="{{ auth()->user()->can('route-admin-assessments-show') ? 6 : 4 }}">{{ $filter || $search !== '' ? 'No recipients match these filters.' : 'No recipients linked yet. Add a recipient to this distribution.' }}</td></tr> @endforelse
            </tbody></table></div>
            <div class="admin-pagination">{{ $recipients->links() }}</div>
        @else
            <p class="admin-help">Recipient details are not included in your permissions.</p>
        @endif
        @if($recipients)
            @foreach($recipients as $person)
                @php($eventAssessment = $eventAssessmentByPerson?->get($person->id))
                @php($modalAssessment = $eventAssessment['latest'] ?? $person->latestAssessment)
                @include('admin.people._record-modals', ['person' => $person, 'legacyPhotos' => $legacyPhotos, 'assessmentOverride' => $modalAssessment, 'assessmentContext' => $eventAssessment ? 'Recipient and assessment at this distribution' : 'Recipient and latest assessment (outside this distribution)', 'includeDeleteModal' => false, 'showPageLinks' => false])
            @endforeach
        @endif
        @can('route-admin-people-store')@can('route-admin-people-distributions-store')@include('admin.people._modal-form', ['person' => $newPerson, 'modalId' => 'event-recipient-create', 'creating' => true, 'preferredEventId' => $event->id])@endcan @endcan
        @if($pendingHistoricalCount > 0)
            @can('route-admin-distributions-verify-historical')
                @can('route-admin-assessments-verify-historical')
                    <dialog class="admin-dialog admin-event-validation-dialog" id="event-bulk-verification" aria-labelledby="event-bulk-verification-title" @if(old('_modal') === 'event-bulk-verification') open @endif>
                        <div class="admin-dialog-head"><div><p class="admin-eyebrow">Distribution review</p><h2 id="event-bulk-verification-title">Validate all pending old records?</h2><p>{{ $event->name }}</p></div><button type="button" class="admin-dialog-close" data-dialog-close aria-label="Close dialog">&times;</button></div>
                        <p>This will mark <strong>{{ number_format($pendingHistoricalCount) }} historical {{ $pendingHistoricalCount === 1 ? 'assessment' : 'assessments' }}</strong> in this distribution as validated under your account. Already validated records will stay unchanged.</p>
                        <p class="admin-help">Review the original records before confirming. This action does not confirm a device handover, photo identity, or media consent.</p>
                        @if(old('_modal') === 'event-bulk-verification' && $errors->any())<div class="admin-error" role="alert">{{ $errors->first() }}</div>@endif
                        <form method="POST" action="{{ route('admin.distributions.verify-historical', $event) }}">@csrf
                            <input type="hidden" name="_modal" value="event-bulk-verification">
                            <input type="hidden" name="expected_pending_count" value="{{ $pendingHistoricalCount }}">
                            <label class="admin-wide-label">What did you check?<textarea name="verification_note" rows="3" maxlength="2000" required>{{ old('verification_note') }}</textarea></label>
                            <label class="admin-followup-confirm"><input type="checkbox" name="review_confirmed" value="1" required> I checked all {{ number_format($pendingHistoricalCount) }} pending historical assessments against the available source information.</label>
                            <div class="admin-dialog-actions"><button class="admin-secondary-button" type="button" data-dialog-close>Cancel</button><button class="admin-primary-link" type="submit">Validate all pending records</button></div>
                        </form>
                    </dialog>
                @endcan
            @endcan
        @endif
        @can('route-admin-distributions-destroy')@include('admin.distributions._record-modals', ['event' => $event])@endcan
    </div>
</x-admin-layout>
