@php($assessment = $assessmentOverride ?? $person->latestAssessment)
<dialog class="admin-dialog admin-person-view-dialog" id="person-view-{{ $person->id }}" aria-labelledby="person-view-title-{{ $person->id }}" @if(old('_modal') === 'person-view-'.$person->id) open @endif>
    <div class="admin-person-modal-bar">
        <div class="admin-dialog-head"><div><p class="admin-eyebrow">Recipient #{{ $person->id }}</p><h2 id="person-view-title-{{ $person->id }}">{{ $person->full_name }}</h2><p>{{ $assessment ? ($assessmentContext ?? 'Recipient and latest assessment') : 'Recipient profile' }}</p></div><button type="button" class="admin-dialog-close" data-dialog-close aria-label="Close dialog">&times;</button></div>
        @can('route-admin-assessments-show')
        @if($assessment)
            <div class="admin-person-view-tabs" role="tablist" aria-label="Recipient record sections" data-person-view-tabs>
                <button type="button" id="person-view-overview-tab-{{ $person->id }}" role="tab" aria-selected="true" aria-controls="person-view-overview-{{ $person->id }}" data-person-view-tab="overview">Overview</button>
                <button type="button" id="person-view-assessment-tab-{{ $person->id }}" role="tab" aria-selected="false" aria-controls="person-view-assessment-{{ $person->id }}" data-person-view-tab="assessment">Assessment</button>
                @if($assessment->legacySource || $person->pendingLegacyAssessment)<button type="button" id="person-view-original-tab-{{ $person->id }}" role="tab" aria-selected="false" aria-controls="person-view-original-{{ $person->id }}" data-person-view-tab="original">Original data</button>@endif
            </div>
        @endif
        @endcan
    </div>
    @can('route-admin-assessments-show')
        @if($assessment)
            <div class="admin-person-view-panel" id="person-view-overview-{{ $person->id }}" role="tabpanel" aria-labelledby="person-view-overview-tab-{{ $person->id }}" data-person-view-panel="overview">
            <section class="admin-modal-photo-intro" aria-label="Before and after photos"><div class="admin-modal-photos">
                @foreach(['before' => 'Before', 'after' => 'After'] as $kind => $label)
                    @php($uploadedPhoto = $assessment->photos->where('kind', $kind)->sortByDesc('created_at')->first())
                    @php($displayUploaded = $uploadedPhoto && auth()->user()->can('route-admin-assessment-photos-show'))
                    @php($displayLegacy = ! $displayUploaded && auth()->user()->can('route-admin-assessments-legacy-photo') && ($legacyPhotos[$assessment->id][$kind] ?? false))
                    <figure><figcaption>{{ $label }}</figcaption>
                        @if($displayUploaded)<a href="{{ route('admin.assessment-photos.show', $uploadedPhoto) }}" target="_blank" rel="noopener" aria-label="Open {{ strtolower($label) }} assessment photo"><img src="{{ route('admin.assessment-photos.show', $uploadedPhoto) }}" alt="{{ $label }} assessment photo" loading="lazy"></a>
                        @elseif($displayLegacy)<a href="{{ route('admin.assessments.legacy-photo', [$assessment, $kind]) }}" target="_blank" rel="noopener" aria-label="Open unverified historical {{ strtolower($label) }} photo match"><img src="{{ route('admin.assessments.legacy-photo', [$assessment, $kind]) }}" alt="Unverified historical {{ strtolower($label) }} photo match" loading="lazy" referrerpolicy="no-referrer"></a><small>Historical match, unverified</small>
                        @else<span class="admin-modal-photo-empty">No photo available</span>@endif
                    </figure>
                @endforeach
            </div>@if($assessment->legacySource)<p class="admin-help">Historical photo matches are private and need identity review.</p>@endif</section>
            <div class="admin-modal-story-rating-grid">
            <section class="admin-modal-section"><h3>Disability and story</h3><dl class="admin-person-details"><div class="admin-modal-wide"><dt>Person's story</dt><dd class="admin-preserve-lines">{{ $assessment->disability_story ?: 'Not recorded' }}</dd></div><div><dt>Cause of disability</dt><dd>{{ $assessment->cause_description ?: 'Not recorded' }}</dd></div><div><dt>Diagnosis</dt><dd>{{ implode(', ', $assessment->diagnoses ?? []) ?: ($assessment->legacySource?->raw_payload['disability'] ?? 'Not recorded') }} {{ $assessment->diagnosis_other }}</dd></div><div><dt>Current mobility</dt><dd class="admin-preserve-lines">{{ $assessment->current_mobility ?: 'Not recorded' }}</dd></div><div><dt>Hopes</dt><dd class="admin-preserve-lines">{{ $assessment->mobility_hopes ?: 'Not recorded' }}</dd></div>@if($assessment->conversation_notes)<div class="admin-modal-wide"><dt>Conversation notes</dt><dd class="admin-preserve-lines">{{ $assessment->conversation_notes }}</dd></div>@endif @if($assessment->other_notes)<div class="admin-modal-wide"><dt>Other notes</dt><dd class="admin-preserve-lines">{{ $assessment->other_notes }}</dd></div>@endif</dl></section>
            <section class="admin-modal-section"><h3>Assessment story rating</h3><p class="admin-help">Rate the information and story recorded during this assessment.</p>
                @if($person->latestRatedAssessment && $person->latestRatedAssessment->id !== $assessment->id)<p class="admin-help">{{ isset($assessmentContext) ? 'Another' : 'An earlier' }} assessment was rated {{ $person->latestRatedAssessment->story_rating }} of 5 stars. <a href="{{ route('admin.assessments.show', $person->latestRatedAssessment) }}">View that assessment</a></p>@endif
                @if(old('_modal') === 'person-view-'.$person->id && session('status'))<p class="admin-notice" role="status">{{ session('status') }}</p>@endif
                @can('route-admin-people-assessment-rating-update')
                    @if(old('_modal') === 'person-view-'.$person->id && $errors->any())<div class="admin-error" role="alert">{{ $errors->first() }}</div>@endif
                    <form method="POST" action="{{ route('admin.people.assessment-rating.update', $person) }}">@csrf @method('PUT')<input type="hidden" name="_modal" value="person-view-{{ $person->id }}"><input type="hidden" name="assessment_id" value="{{ $assessment->id }}"><fieldset class="admin-star-rating"><legend>Stars</legend>@for($star = 1; $star <= 5; $star++)<label><input type="radio" name="story_rating" value="{{ $star }}" @checked((int) old('story_rating', $assessment->story_rating) === $star) required><span aria-hidden="true">★</span><span class="admin-sr-only">{{ $star }} {{ $star === 1 ? 'star' : 'stars' }}</span></label>@endfor</fieldset><button class="admin-primary-link" type="submit">Save rating</button></form>
                @else
                    <p>{{ $assessment->story_rating ? $assessment->story_rating.' of 5 stars' : 'Not rated yet' }}</p>
                @endcan
            </section>
            </div>
            @can('route-admin-people-index')@include('admin.people._recipient-details')@endcan
            </div>
            <div class="admin-person-view-panel" id="person-view-assessment-{{ $person->id }}" role="tabpanel" aria-labelledby="person-view-assessment-tab-{{ $person->id }}" data-person-view-panel="assessment">
            <section class="admin-modal-section"><h3>Assessment and mobility</h3><dl class="admin-person-details">
                <div><dt>Assessment status</dt><dd>{{ $assessment->status === 'legacy_unverified' ? 'Historical, needs review' : ucfirst(str_replace('_', ' ', $assessment->status)) }}</dd></div>
                <div><dt>Assessment date</dt><dd>{{ $assessment->assessed_on?->format('d M Y') ?: 'Not recorded' }}</dd></div>
                <div><dt>Intake code</dt><dd>{{ $assessment->intake_code ?: 'Not recorded' }}</dd></div>
                <div><dt>Subcounty</dt><dd>{{ $assessment->subcounty?->name ?: 'Not recorded' }}</dd></div>
                <div><dt>Age and gender</dt><dd>{{ $assessment->age_years ?? 'Not recorded' }} / {{ $assessment->gender ?: 'Not recorded' }}</dd></div>
                <div><dt>Device considered</dt><dd>{{ trim(($assessment->device_requested ?: '').' '.($assessment->device_size ?: '')) ?: 'Not recorded' }}</dd></div>
                <div><dt>Wearing</dt><dd>{{ $assessment->wearing ?: 'Not recorded' }}</dd></div>
                <div><dt>Why a device was not given</dt><dd class="admin-preserve-lines">{{ $assessment->not_given_reason ?: 'Not recorded' }}</dd></div>
                <div><dt>Has a wheelchair</dt><dd>{{ $assessment->has_wheelchair === null ? 'Not recorded' : ($assessment->has_wheelchair ? 'Yes' : 'No') }}</dd></div>
                <div><dt>Has a wheelchair — details</dt><dd class="admin-preserve-lines">{{ $assessment->has_wheelchair_explanation ?: 'Not recorded' }}</dd></div>
                <div><dt>Ever had a wheelchair</dt><dd>{{ $assessment->ever_had_wheelchair === null ? 'Not recorded' : ($assessment->ever_had_wheelchair ? 'Yes' : 'No') }}</dd></div>
                <div><dt>Previous wheelchair — details</dt><dd class="admin-preserve-lines">{{ $assessment->ever_had_wheelchair_explanation ?: 'Not recorded' }}</dd></div>
            </dl><p class="admin-help">A considered device is not proof that one was handed over.</p></section>
            <details class="admin-modal-accordion"><summary>Measurements</summary><section class="admin-modal-section"><dl class="admin-person-details admin-person-measurements"><div><dt>Back</dt><dd>{{ $assessment->back_measurement ?: 'Not recorded' }}</dd></div><div><dt>Thigh</dt><dd>{{ $assessment->thigh_measurement ?: 'Not recorded' }}</dd></div><div><dt>Leg</dt><dd>{{ $assessment->leg_measurement ?: 'Not recorded' }}</dd></div><div><dt>Hips width</dt><dd>{{ $assessment->hips_width ?: 'Not recorded' }}</dd></div></dl></section></details>
            <details class="admin-modal-accordion"><summary>Visit notes and follow up</summary><section class="admin-modal-section"><dl class="admin-person-details">
                <div><dt>Thanksgiving message</dt><dd class="admin-preserve-lines">{{ $assessment->thanksgiving_message ?: 'Not recorded' }}</dd></div>
                <div><dt>Evangelism notes</dt><dd class="admin-preserve-lines">{{ $assessment->evangelism_notes ?: 'Not recorded' }}</dd></div>
                <div><dt>Salvation status</dt><dd>{{ $assessment->salvation_status ?: 'Not recorded' }}</dd></div>
                <div><dt>Church referral</dt><dd>{{ $assessment->church_referral ?: 'Not recorded' }}</dd></div>
                <div><dt>Staff or volunteers</dt><dd>{{ $assessment->staff_volunteer_names ?: ($assessment->assessor?->name ?: 'Not recorded') }}</dd></div>
                <div><dt>Historical follow up</dt><dd>{{ $assessment->legacy_followup === null ? 'Not recorded' : ($assessment->legacy_followup ? 'Yes' : 'No') }}</dd></div>
                <div><dt>Before photo number</dt><dd>{{ $assessment->before_photo_number ?: 'Not recorded' }}</dd></div>
                <div><dt>After photo number</dt><dd>{{ $assessment->after_photo_number ?: 'Not recorded' }}</dd></div>
                @unless($assessment->legacySource)
                    <div><dt>Registration complete</dt><dd>{{ $assessment->registration_complete ? 'Yes' : 'No' }}</dd></div>
                    <div><dt>Assessment complete</dt><dd>{{ $assessment->assessment_complete ? 'Yes' : 'No' }}</dd></div>
                    <div><dt>Safety lesson received</dt><dd>{{ $assessment->safety_lesson_received ? 'Yes' : 'No' }}</dd></div>
                    <div><dt>Therapy received</dt><dd>{{ $assessment->therapy_received ? 'Yes' : 'No' }}</dd></div>
                    <div><dt>Released to go</dt><dd>{{ $assessment->released_to_go ? 'Yes' : 'No' }}</dd></div>
                @endunless
            </dl></section></details>
            @if($assessment->mediaConsents->isNotEmpty())
                <details class="admin-modal-accordion"><summary>Photo and recording consent</summary><section class="admin-modal-section"><dl class="admin-person-details">@foreach($assessment->mediaConsents as $consent)<div><dt>Decision{{ $assessment->mediaConsents->count() > 1 ? ' #'.$loop->iteration : '' }}</dt><dd>{{ ucfirst(str_replace('_', ' ', $consent->status)) }}{{ $consent->signed_on ? ' · '.$consent->signed_on->format('d M Y') : '' }}@if($consent->signer_name)<br>Signed by {{ $consent->signer_name }}@endif @if($consent->guardian_name)<br>Guardian: {{ $consent->guardian_name }}{{ $consent->guardian_signed_on ? ' · '.$consent->guardian_signed_on->format('d M Y') : '' }}@endif @if($consent->document_path)<br>@can('route-admin-media-consents-download')<a href="{{ route('admin.media-consents.download', $consent) }}">View signed form</a>@else Signed form on file @endcan @endif</dd></div>@endforeach</dl></section></details>
            @endif
            </div>
            @if($assessment->legacySource || $person->pendingLegacyAssessment)
            <div class="admin-person-view-panel" id="person-view-original-{{ $person->id }}" role="tabpanel" aria-labelledby="person-view-original-tab-{{ $person->id }}" data-person-view-panel="original">
            @if($assessment->legacySource)
                <section class="admin-modal-section"><h3>Original historical questionnaire</h3><p class="admin-help">These are the unchanged answers from {{ $assessment->legacySource->source_table }}, record {{ $assessment->legacySource->source_row_id }}. Old dates may be edit dates.</p><details class="admin-original-answers"><summary>Show all {{ count($assessment->legacySource->raw_payload) }} original fields</summary><dl class="admin-person-details">@foreach($assessment->legacySource->raw_payload as $field => $value)<div><dt>{{ str_replace('_', ' ', $field) }}</dt><dd class="admin-preserve-lines">{{ is_scalar($value) ? ($value === '' ? 'Not recorded' : $value) : ($value === null ? 'Not recorded' : json_encode($value)) }}</dd></div>@endforeach</dl></details></section>
            @endif
            @if($assessment->legacySource)
                <section class="admin-modal-section"><h3>Historical data review</h3>
                    @if($assessment->legacy_verified_at)<p class="admin-verified-badge">Old data verified {{ $assessment->legacy_verified_at->format('d M Y') }}</p>
                    @else<p class="admin-help">The original record still needs a staff review.</p>@can('route-admin-assessments-verify-historical')<a class="admin-primary-link" href="{{ route('admin.assessments.show', $assessment) }}#historical-verification">Verify old data</a>@endcan @endif
                </section>
            @endif
            @if($person->pendingLegacyAssessment && $person->pendingLegacyAssessment->id !== $assessment->id)
                <section class="admin-modal-section"><h3>Historical data review</h3><p class="admin-help">An earlier historical record still needs a staff review.</p>@can('route-admin-assessments-verify-historical')<a class="admin-primary-link" href="{{ route('admin.assessments.show', $person->pendingLegacyAssessment) }}#historical-verification">Verify old data</a>@endcan</section>
            @endif
            </div>
            @endif
        @else <p class="admin-help">No assessment recorded yet.</p> @endif
    @endcan
    @can('route-admin-people-index')
        @if(! $assessment || ! auth()->user()->can('route-admin-assessments-show'))
            @include('admin.people._recipient-details')
        @endif
    @endcan
    <div class="admin-dialog-actions"><button class="admin-secondary-button" type="button" data-dialog-close>Close</button>@if($showPageLinks ?? true)@can('route-admin-people-show')<a class="admin-primary-link" href="{{ route('admin.people.show', $person) }}">Open full record</a>@endcan @if($assessment)@can('route-admin-assessments-show')<a class="admin-primary-link" href="{{ route('admin.assessments.show', $assessment) }}">Full assessment</a>@endcan @endif @endif</div>
</dialog>

@if($includeDeleteModal ?? true)@can('route-admin-people-destroy')<dialog class="admin-dialog" id="person-delete-{{ $person->id }}" aria-labelledby="person-delete-title-{{ $person->id }}">
    <div class="admin-dialog-head"><div><h2 id="person-delete-title-{{ $person->id }}">Delete recipient?</h2><p>Review the record before removing it.</p></div><button type="button" class="admin-dialog-close" data-dialog-close aria-label="Close dialog">&times;</button></div>
    <div class="admin-person-delete-note"><strong>{{ $person->full_name }}</strong><p>@if($person->assessments_count || $person->media_consents_count || $person->distributionEvents->isNotEmpty()) This recipient has assessment, consent or distribution records and cannot be deleted. @else This recipient will be archived. @endif</p></div>
    <div class="admin-dialog-actions"><button class="admin-secondary-button" type="button" data-dialog-close>Cancel</button>@if(! $person->assessments_count && ! $person->media_consents_count && $person->distributionEvents->isEmpty())<form method="POST" action="{{ route('admin.people.destroy', $person) }}">@csrf @method('DELETE')<button class="admin-person-delete-confirm" type="submit">Delete recipient</button></form>@endif</div>
</dialog>
@endcan @endif
