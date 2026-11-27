<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Person;
use App\Models\DistributionEvent;
use App\Models\District;
use App\Support\PersonPhone;
use App\Support\PersonPhoneGuard;
use App\Support\AdminRedirect;
use App\Support\RecipientViewModal;
use App\Support\LegacyEventLocations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PersonController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $modal = app(RecipientViewModal::class);
        $people = $this->filteredPeople($request)->with($modal->relations($request->user()))->withCount(['assessments', 'mediaConsents'])->withExists(['assessments as has_legacy_assessment' => fn ($query) => $query->whereHas('legacySource')])
            ->latest()->paginate(25)->withQueryString();
        if ($people->total() > 0 && $people->currentPage() > $people->lastPage()) {
            return redirect()->route('admin.people.index', collect($request->query())->except('page')->all());
        }

        $legacyPhotos = $modal->legacyPhotos($people->map(fn (Person $person) => $person->latestAssessment), $request->user());

        return view('admin.people.index', ['people' => $people, 'newPerson' => new Person,
            'events' => DistributionEvent::orderByDesc('event_date')->orderByDesc('id')->get(['id', 'name', 'event_date']),
            'legacyPhotos' => $legacyPhotos,
            'districtEventIds' => $this->districtEventIds($request->input('district'))]);
    }

    public function export(Request $request): StreamedResponse
    {
        $people = $this->filteredPeople($request)->with(['latestAssessment.district', 'distributionEvents.district'])
            ->withCount('assessments')->withExists(['assessments as has_legacy_assessment' => fn ($query) => $query->whereHas('legacySource')])->latest();

        return response()->streamDownload(function () use ($people): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Recipient number', 'Name', 'Phone', 'District', 'Distribution events', 'Assessments', 'Registered date'], ',', '"', '');
            foreach ($people->lazy(250) as $person) {
                $safe = fn (string $value) => preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $value) ? "'".$value : $value;
                $district = $person->distributionEvents->sortByDesc('event_date')->first()?->district?->name ?: $person->latestAssessment?->district?->name ?: '';
                $eventNames = $person->distributionEvents->pluck('name')->join('; ');
                $phone = filled($person->phone) ? "'".$person->phone : '';
                fputcsv($output, [$person->id, $safe($person->full_name), $phone, $safe($district), $safe($eventNames), $person->assessments_count, $person->has_legacy_assessment ? 'Historical — date unknown' : $person->created_at?->format('Y-m-d')], ',', '"', '');
            }
            fclose($output);
        }, 'people-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filteredPeople(Request $request): Builder
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:180'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => array_filter(['nullable', 'date_format:Y-m-d', $request->filled('date_from') ? 'after_or_equal:date_from' : null]),
            'event_id' => ['nullable', 'integer', 'exists:distribution_events,id'],
            'district' => ['nullable', 'string', 'max:120'],
        ]);

        $districtScope = $this->districtEventScope($filters['district'] ?? null);

        return Person::query()
            ->when(filled($filters['district'] ?? null), fn (Builder $query) => $query->where(function (Builder $people) use ($districtScope) {
                $people->whereHas('distributionEvents', fn (Builder $events) => $events->whereIn('distribution_events.id', $districtScope['single']))
                    ->orWhereHas('assessments', fn (Builder $assessments) => $assessments->whereIn('distribution_event_id', $districtScope['single']))
                    ->orWhereHas('assessments', fn (Builder $assessments) => $assessments->whereIn('distribution_event_id', $districtScope['shared'])->whereIn('district_id', $districtScope['districts']));
            }))
            ->when(filled($filters['event_id'] ?? null), fn (Builder $query) => $query->where(function (Builder $people) use ($filters) {
                $people->whereHas('distributionEvents', fn (Builder $events) => $events->where('distribution_events.id', $filters['event_id']))
                    ->orWhereHas('assessments', fn (Builder $assessments) => $assessments->where('distribution_event_id', $filters['event_id']));
            }))
            ->when(filled($filters['date_from'] ?? null) || filled($filters['date_to'] ?? null), fn (Builder $query) => $query->whereDoesntHave('assessments.legacySource'))
            ->when(filled($filters['q'] ?? null), fn (Builder $query) => $query->matchingSearch($filters['q']))
            ->when(filled($filters['date_from'] ?? null), fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['date_from']))
            ->when(filled($filters['date_to'] ?? null), fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['date_to']));
    }

    private function districtEventIds(?string $district): array
    {
        $scope = $this->districtEventScope($district);

        return array_merge($scope['single'], $scope['shared']);
    }

    private function districtEventScope(?string $district): array
    {
        if (blank($district)) return ['single' => [], 'shared' => [], 'districts' => []];
        $target = LegacyEventLocations::normalize($district);
        $registry = app(LegacyEventLocations::class)->registryDistricts(DB::connection());
        $scope = ['single' => [], 'shared' => [], 'districts' => District::all(['id', 'name'])->filter(fn (District $item) => LegacyEventLocations::normalize($item->name) === $target)->modelKeys()];

        foreach (DistributionEvent::with('district')->get() as $event) {
            if ($event->district?->name) {
                if (LegacyEventLocations::normalize($event->district->name) === $target) $scope['single'][] = $event->id;
                continue;
            }
            $names = $registry[LegacyEventLocations::normalize($event->legacy_table)] ?? [];
            if ($names && isset($names[$target])) $scope[count($names) > 1 ? 'shared' : 'single'][] = $event->id;
            elseif (! $names && $target === LegacyEventLocations::normalize('District not recorded')) $scope['single'][] = $event->id;
        }

        return $scope;
    }

    public function create(): View
    {
        return view('admin.people.form', ['person' => new Person,
            'events' => auth()->user()->can('route-admin-people-distributions-store') ? DistributionEvent::orderByDesc('event_date')->orderByDesc('id')->get(['id', 'name']) : collect()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:180'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9() .\/-]+$/', function ($attribute, $value, $fail) {
                $length = strlen(preg_replace('/\D+/', '', $value));
                if ($length < 7 || $length > 15) $fail('Enter a phone number with 7 to 15 digits.');
            }],
            'nin' => ['nullable', 'string', 'max:30'],
            'event_id' => ['nullable', 'integer', 'exists:distribution_events,id'],
        ]);
        if (filled($data['event_id'] ?? null)) abort_unless($request->user()->can('route-admin-people-distributions-store'), 403);
        return PersonPhoneGuard::synchronized($data['phone'] ?? null, function () use ($request, $data) {
            if ($warning = $this->checkDuplicatePhone($request, $data)) return $warning;
            $person = DB::transaction(function () use ($data, $request) {
                $person = Person::create(collect($data)->except('event_id')->all() + ['created_by' => $request->user()->id]);
                if (filled($data['event_id'] ?? null)) $person->distributionEvents()->attach($data['event_id'], ['assigned_directly' => true]);
                return $person;
            });
            return AdminRedirect::firstAllowed(['admin.people.show' => [$person], 'admin.people.index' => []])->with('status', 'Recipient registered. Add an assessment when ready.');
        });
    }

    public function show(Person $person): View
    {
        $person->load(['distributionEvents.district', 'latestAssessment.district']);
        if (auth()->user()->can('route-admin-assessments-index')) {
            $person->load(['assessments' => fn ($query) => $query->with('distributionEvent')->latest()]);
        }

        return view('admin.people.show', ['person' => $person,
            'events' => auth()->user()->can('route-admin-people-distributions-store') ? DistributionEvent::orderByDesc('event_date')->orderByDesc('id')->get(['id', 'name', 'event_date']) : collect()]);
    }

    public function rateAssessment(Request $request, Person $person): RedirectResponse
    {
        abort_unless($request->user()->can('route-admin-assessments-show'), 403);
        $data = $request->validate([
            'assessment_id' => ['required', 'integer'],
            'story_rating' => ['required', 'integer', 'between:1,5'],
        ]);
        $assessment = $person->assessments()->findOrFail($data['assessment_id']);
        $assessment->update(['story_rating' => $data['story_rating'], 'story_rated_by' => $request->user()->id]);

        return back()->with('status', 'Assessment story rating saved.')
            ->withInput(['_modal' => 'person-view-'.$person->id]);
    }

    public function attachDistribution(Request $request, Person $person): RedirectResponse
    {
        $data = $request->validate(['event_id' => ['required', 'integer', 'exists:distribution_events,id']]);
        DB::transaction(function () use ($person, $data): void {
            $recipient = Person::whereKey($person->id)->lockForUpdate()->firstOrFail();
            $recipient->distributionEvents()->syncWithoutDetaching([$data['event_id'] => ['assigned_directly' => true]]);
        });

        return back()->with('status', 'Recipient linked to the distribution event.');
    }

    public function detachDistribution(Person $person, DistributionEvent $event): RedirectResponse
    {
        $removed = DB::transaction(function () use ($person, $event): bool {
            $recipient = Person::whereKey($person->id)->lockForUpdate()->firstOrFail();
            if ($recipient->assessments()->where('distribution_event_id', $event->id)->exists()) return false;
            $recipient->distributionEvents()->detach($event->id);

            return true;
        });
        if (! $removed) {
            return back()->withErrors(['event_id' => 'This event is used by an assessment. Change the assessment event first.']);
        }

        return back()->with('status', 'Recipient removed from the distribution event.');
    }

    public function edit(Person $person): View
    {
        return view('admin.people.form', compact('person'));
    }

    public function update(Request $request, Person $person): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:180'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9() .\/-]+$/', function ($attribute, $value, $fail) {
                $length = strlen(preg_replace('/\D+/', '', $value));
                if ($length < 7 || $length > 15) $fail('Enter a phone number with 7 to 15 digits.');
            }],
            'nin' => ['nullable', 'string', 'max:30'],
        ]);
        return PersonPhoneGuard::synchronized($data['phone'] ?? null, function () use ($request, $data, $person) {
            if (PersonPhone::normalize($data['phone'] ?? null) !== PersonPhone::normalize($person->phone)) {
                if ($warning = $this->checkDuplicatePhone($request, $data, $person)) return $warning;
            }
            if (blank($data['nin'] ?? null)) unset($data['nin']);
            $person->update($data);
            return AdminRedirect::firstAllowed(['admin.people.show' => [$person], 'admin.people.index' => []])->with('status', 'Person updated.');
        });
    }

    private function checkDuplicatePhone(Request $request, array $data, ?Person $person = null): ?RedirectResponse
    {
        $number = PersonPhone::normalize($data['phone'] ?? null);
        if ($number === null) return null;

        $matches = Person::withTrashed()->whereNotNull('phone')
            ->when($person, fn (Builder $query) => $query->where('id', '<>', $person->id))
            ->orderBy('id')->get(['id', 'full_name', 'phone', 'deleted_at'])
            ->filter(fn (Person $candidate) => PersonPhone::normalize($candidate->phone) === $number)->values();
        if ($matches->isEmpty()) return null;

        $token = hash_hmac('sha256', json_encode([
            $request->user()->id, $person?->id, trim($data['full_name']), $number, $data['event_id'] ?? null, $matches->modelKeys(),
        ], JSON_THROW_ON_ERROR), config('app.key'));

        if ($request->boolean('confirm_duplicate') && hash_equals($token, (string) $request->input('duplicate_token'))) return null;

        return back()->withInput($request->except(['nin', '_token', 'confirm_duplicate', 'duplicate_token']))
            ->with('duplicate_review', [
                'token' => $token,
                'matches' => $matches->take(10)->map(fn (Person $candidate) => [
                    'id' => $candidate->id, 'name' => $candidate->full_name, 'archived' => $candidate->trashed(),
                ])->all(),
                'count' => $matches->count(),
                'nin_cleared' => filled($data['nin'] ?? null),
            ])->withErrors(['phone' => 'This phone number is already recorded. Review the matching people before continuing.']);
    }

    public function destroy(Person $person): RedirectResponse
    {
        if ($person->assessments()->exists() || $person->distributionEvents()->exists() || $person->mediaConsents()->exists() || $person->therapyChild()->exists()) {
            return redirect()->route('admin.people.index')->withErrors([
                'person' => 'This person cannot be deleted because they have assessments, consent or therapy records.',
            ]);
        }

        $person->delete();

        return redirect()->route('admin.people.index')->with('status', 'Person removed from the registry.');
    }
}
