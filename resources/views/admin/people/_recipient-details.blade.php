<section class="admin-modal-section admin-modal-first-details">
    <h3>Recipient details</h3>
    <dl class="admin-person-details">
        <div><dt>Phone number</dt><dd>{{ $person->phone ?: 'Not recorded' }}</dd></div>
        <div><dt>District</dt><dd>{{ $assessment?->district?->name ?: $person->distributionEvents->first()?->district?->name ?: 'Not recorded' }}</dd></div>
        <div><dt>Distribution events</dt><dd>@forelse($person->distributionEvents as $event)<a href="{{ route('admin.people.index', ['event_id' => $event->id]) }}">{{ $event->name }}</a> @empty {{ $assessment?->distributionEvent?->name ?: 'Not linked' }} @endforelse</dd></div>
        <div><dt>Assessments</dt><dd>{{ $person->assessments_count }}</dd></div>
    </dl>
</section>
