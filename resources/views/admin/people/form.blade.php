<x-admin-layout :title="$person->exists ? 'Edit recipient' : 'Add recipient'">
    <div class="admin-content admin-form-content"><a class="admin-back" href="{{ $person->exists ? route('admin.people.show', $person) : route('admin.people.index') }}">← Recipients</a>
        <div class="admin-page-heading"><div><h1>{{ $person->exists ? 'Edit recipient' : 'Add recipient' }}</h1><p>Enter contact details. An assessment can be added afterward.</p></div></div>
        @if($errors->any()) <div class="admin-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div> @endif
        <form class="admin-form-card" method="POST" action="{{ $person->exists ? route('admin.people.update', $person) : route('admin.people.store') }}">@csrf @if($person->exists) @method('PUT') @endif
            <div class="admin-field-grid">
                <label>Full name<input name="full_name" value="{{ old('full_name', $person->full_name) }}" required maxlength="180"></label>
                <label>Phone number<input name="phone" value="{{ old('phone', $person->phone) }}" maxlength="40" inputmode="tel"></label>
                <label>NIN <small>(optional, stored encrypted)</small><input name="nin" value="" maxlength="30" autocomplete="off" placeholder="{{ $person->exists ? 'Leave blank to keep existing NIN' : '' }}"></label>
                @if(!$person->exists)
                    @can('route-admin-people-distributions-store')
                        <label>Distribution event <small>(optional)</small><select name="event_id"><option value="">Choose later</option>@foreach($events as $event)<option value="{{ $event->id }}" @selected((string) old('event_id') === (string) $event->id)>{{ $event->name }}</option>@endforeach</select></label>
                    @endcan
                @endif
            </div>
            @include('admin.people._duplicate-review')
            <div class="admin-form-actions"><button class="admin-primary-link" type="submit">Save recipient</button></div>
        </form>
    </div>
</x-admin-layout>
