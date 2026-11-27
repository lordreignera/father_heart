<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\District;
use App\Models\DistributionEvent;
use App\Models\Person;
use App\Support\LegacyEventLocations;
use App\Support\RecipientViewModal;
use App\Support\AdminRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DistributionEventController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) ($request->validate(['district' => ['nullable', 'string', 'max:120']])['district'] ?? ''));
        $historicalDistricts = app(LegacyEventLocations::class)->registryDistricts(DB::connection());
        $allEvents = DistributionEvent::with(['district', 'subcounty'])->withCount(['assessments', 'recipients'])
            ->orderByDesc('event_date')->orderByDesc('id')->get();
        $districts = District::orderBy('name')->get();
        $canonicalDistrictIds = $districts->mapWithKeys(fn (District $district) => [LegacyEventLocations::normalize($district->name) => $district->id]);
        $groups = [];
        foreach ($allEvents as $event) {
            $names = $event->district?->name ? [$event->district->name]
                : array_values($historicalDistricts[LegacyEventLocations::normalize($event->legacy_table)] ?? []);
            if (! $names) $names = ['District not recorded'];
            foreach ($names as $name) {
                if ($search !== '' && mb_stripos($name, $search) === false) continue;
                $key = LegacyEventLocations::normalize($name);
                $groups[$key]['name'] = $name;
                $groups[$key]['district_id'] ??= $event->district_id ?: $canonicalDistrictIds->get($key);
                $groups[$key]['events'][] = $event;
            }
        }
        $grouped = collect($groups)->sort(function (array $a, array $b): int {
            if ($a['name'] === 'District not recorded' && $b['name'] === 'District not recorded') return 0;
            if ($a['name'] === 'District not recorded') return 1;
            if ($b['name'] === 'District not recorded') return -1;
            return count($b['events']) <=> count($a['events']) ?: strcasecmp($a['name'], $b['name']);
        })->values();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $districtGroups = new LengthAwarePaginator($grouped->forPage($page, 10)->values(), $grouped->count(), 10, $page, [
            'path' => $request->url(), 'query' => $request->query(),
        ]);

        return view('admin.distributions.index', [
            'districtGroups' => $districtGroups,
            'visibleEvents' => $districtGroups->getCollection()->flatMap(fn (array $group) => $group['events'])->unique('id'),
            'districts' => $districts,
            'newEvent' => new DistributionEvent,
            'historicalDistricts' => $historicalDistricts,
        ]);
    }

    public function create(): View
    {
        return $this->form(new DistributionEvent);
    }

    public function store(Request $request): RedirectResponse
    {
        $event = DistributionEvent::create($this->validated($request));

        return AdminRedirect::firstAllowed(['admin.distributions.show' => [$event], 'admin.distributions.index' => []])->with('status', 'Distribution event created.');
    }

    public function show(Request $request, DistributionEvent $distribution): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'filter' => ['nullable', 'in:old_device,follow_up'],
        ]);
        $search = trim((string) ($validated['q'] ?? ''));
        $filter = $validated['filter'] ?? null;
        $canSeePeople = $request->user()->can('route-admin-people-index');
        $canSeeAssessments = $request->user()->can('route-admin-assessments-show');
        abort_if($filter && ! $canSeeAssessments, 403);
        $distribution->load(['district', 'subcounty'])->loadCount(['assessments', 'recipients']);

        $modal = app(RecipientViewModal::class);
        $assessmentRelations = ['legacySource', 'district', 'subcounty'];
        if ($canSeeAssessments) array_push($assessmentRelations, 'photos', 'mediaConsents', 'assessor', 'legacyVerifier');
        $eventAssessments = $canSeeAssessments
            ? $distribution->assessments()->with($assessmentRelations)->orderByDesc('id')->get()
            : collect();
        $eventAssessmentByPerson = $canSeeAssessments ? $eventAssessments->groupBy('person_id')->map(function ($entries) {
            $latest = $entries->first();
            $reportedDevice = $entries->map(fn (Assessment $assessment) => $this->reportedLegacyDevice($assessment))->first(fn ($value) => $value !== null);
            $followUpReason = $entries->map(fn (Assessment $assessment) => $this->followUpReason($assessment))->first(fn ($value) => $value !== null);

            return compact('latest', 'reportedDevice', 'followUpReason');
        }) : null;

        $recipients = null;
        $recipientTotal = null;
        if ($canSeePeople || $canSeeAssessments) {
            $recipientQuery = Person::query()->where(function ($query) use ($distribution, $canSeePeople) {
                $query->whereHas('assessments', fn ($assessments) => $assessments->where('distribution_event_id', $distribution->id));
                if ($canSeePeople) $query->orWhereHas('distributionEvents', fn ($events) => $events->where('distribution_events.id', $distribution->id));
            });
            $recipientTotal = (clone $recipientQuery)->count();
            $recipientQuery->matchingSearch($search);
            if ($filter) {
                $field = $filter === 'old_device' ? 'reportedDevice' : 'followUpReason';
                $matchingPersonIds = $eventAssessmentByPerson
                    ->filter(fn (array $row) => $row[$field] !== null)->keys()->all();
                $recipientQuery->whereKey($matchingPersonIds);
            }
            if ($canSeePeople) $recipientQuery->with($modal->relations($request->user()))->withCount(['assessments', 'mediaConsents']);
            elseif ($canSeeAssessments) $recipientQuery->with(['latestRatedAssessment', 'pendingLegacyAssessment']);
            $recipients = $recipientQuery->withCount(['assessments as event_assessments_count' => fn ($assessments) => $assessments->where('distribution_event_id', $distribution->id)])
                ->orderBy('full_name')->paginate(25)->withQueryString();
        }

        $modalAssessments = $recipients ? $recipients->getCollection()->map(function (Person $person) use ($eventAssessmentByPerson) {
            $eventRecord = $eventAssessmentByPerson?->get($person->id);
            return $eventRecord['latest'] ?? $person->latestAssessment;
        }) : collect();

        return view('admin.distributions.show', [
            'event' => $distribution,
            'newPerson' => new Person,
            'events' => collect([$distribution]),
            'recipients' => $recipients,
            'recipientTotal' => $recipientTotal,
            'eventAssessmentByPerson' => $eventAssessmentByPerson,
            'legacyPhotos' => $modal->legacyPhotos($modalAssessments, $request->user()),
            'assessmentsDoneCount' => $canSeeAssessments ? $eventAssessments->where('status', '!=', 'draft')->count() : null,
            'reportedDeviceCount' => $canSeeAssessments ? $eventAssessmentByPerson->filter(fn (array $row) => $row['reportedDevice'] !== null)->count() : null,
            'followUpCount' => $canSeeAssessments ? $eventAssessmentByPerson->filter(fn (array $row) => $row['followUpReason'] !== null)->count() : null,
            'pendingHistoricalCount' => $canSeeAssessments ? $eventAssessments->filter(fn (Assessment $assessment) => $assessment->legacySource && ! $assessment->legacy_verified_at)->count() : null,
            'verifiedHistoricalCount' => $canSeeAssessments ? $eventAssessments->filter(fn (Assessment $assessment) => $assessment->legacySource && $assessment->legacy_verified_at)->count() : null,
            'search' => $search,
            'filter' => $filter,
            'historicalDistricts' => app(LegacyEventLocations::class)->registryDistricts(DB::connection()),
        ]);
    }

    private function reportedLegacyDevice(Assessment $assessment): ?string
    {
        $value = $assessment->legacySource?->raw_payload['givemobility'] ?? null;
        if (! is_scalar($value)) return null;
        $device = trim((string) $value);

        return $device !== '' && ! in_array(mb_strtolower($device), ['0', 'no', 'none', 'not given'], true) ? $device : null;
    }

    private function followUpReason(Assessment $assessment): ?string
    {
        $value = $assessment->legacySource?->raw_payload['followup'] ?? null;
        if (is_scalar($value) && in_array(mb_strtolower(trim((string) $value)), ['1', 'yes'], true)) return 'Old follow-up: Yes';
        if ($assessment->status === 'waitlisted') return 'Waitlisted';
        if ($assessment->followup_reason === 'no_device_received') return 'No device received';

        return null;
    }

    public function verifyHistorical(Request $request, DistributionEvent $distribution): RedirectResponse
    {
        abort_unless($request->user()->can('route-admin-distributions-show')
            && $request->user()->can('route-admin-assessments-verify-historical'), 403);

        $data = $request->validate([
            'expected_pending_count' => ['required', 'integer', 'min:1'],
            'review_confirmed' => ['accepted'],
            'verification_note' => ['required', 'string', 'max:2000'],
        ]);

        $updated = DB::transaction(function () use ($distribution, $data, $request): int {
            $ids = Assessment::query()->where('distribution_event_id', $distribution->id)
                ->whereNull('legacy_verified_at')->whereHas('legacySource')
                ->lockForUpdate()->pluck('id');

            if ($ids->count() !== (int) $data['expected_pending_count']) {
                throw ValidationException::withMessages(['verification' => 'The pending count changed. Reload this distribution and review the new count before validating.']);
            }

            $updated = Assessment::query()->whereIn('id', $ids->all())->whereNull('legacy_verified_at')->update([
                'legacy_verified_at' => now(),
                'legacy_verified_by' => $request->user()->id,
                'legacy_verification_note' => $data['verification_note'],
            ]);
            if ($updated !== $ids->count()) {
                throw ValidationException::withMessages(['verification' => 'The pending records changed. Reload this distribution and try again.']);
            }

            return $updated;
        });

        return redirect()->route('admin.distributions.show', $distribution)
            ->with('status', $updated.' historical '.($updated === 1 ? 'assessment was' : 'assessments were').' validated.');
    }

    public function edit(DistributionEvent $distribution): View
    {
        return $this->form($distribution);
    }

    public function update(Request $request, DistributionEvent $distribution): RedirectResponse
    {
        $distribution->update($this->validated($request));

        return AdminRedirect::firstAllowed(['admin.distributions.show' => [$distribution], 'admin.distributions.index' => []])->with('status', 'Distribution event updated.');
    }

    public function destroy(DistributionEvent $distribution): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($distribution): bool {
            $event = DistributionEvent::whereKey($distribution->id)->lockForUpdate()->firstOrFail();
            if ($event->assessments()->exists() || $event->recipients()->exists() || $event->legacy_table) return false;
            $event->delete();
            return true;
        });

        if (! $deleted) return redirect()->route('admin.distributions.index')->withErrors(['event' => 'Events with recipients, assessments or historical source records cannot be deleted.']);
        return redirect()->route('admin.distributions.index')->with('status', 'Distribution event deleted.');
    }

    private function form(DistributionEvent $event): View
    {
        return view('admin.distributions.form', [
            'event' => $event,
            'districts' => District::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'event_date' => ['nullable', 'date'],
            'district_id' => ['nullable', 'exists:districts,id'],
            'subcounty_id' => ['nullable', 'exists:subcounties,id'],
            'status' => ['required', 'in:planned,active,completed,historical'],
            'notes' => ['nullable', 'string'],
        ]);
        if (filled($data['subcounty_id'] ?? null) && ! DB::table('subcounties')
            ->where('id', $data['subcounty_id'])->where('district_id', $data['district_id'] ?? 0)->exists()) {
            throw ValidationException::withMessages(['subcounty_id' => 'Choose a subcounty in the selected district.']);
        }

        return $data;
    }
}
