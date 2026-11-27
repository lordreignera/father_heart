<?php

namespace Tests\Feature;

use App\Models\AssessmentPhoto;
use App\Models\District;
use App\Models\DistributionEvent;
use App\Models\LegacySourceRecord;
use App\Models\Person;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PeopleStoryAndDistrictTest extends TestCase
{
    use RefreshDatabase;

    public function test_recipient_search_finds_saved_and_historical_names_from_any_page(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Administrator'));
        Person::create(['full_name' => 'Nakamatte Norah']);
        Person::create(['full_name' => 'Odong Nes']);

        $this->get(route('admin.people.index', ['q' => 'Nakamatte Norah']))->assertOk()
            ->assertSee('Nakamatte Norah')->assertDontSee('Odong Nes')->assertSee('1 recipient found')
            ->assertSee('Search recipients across all pages')->assertSee('data-table-tools="off"', false);
        $this->get(route('admin.people.index', ['q' => 'Nora']))->assertOk()->assertSee('Nakamatte Norah');
        $this->get(route('admin.people.index', ['q' => 'Norah Nakamatte']))->assertOk()->assertSee('Nakamatte Norah');
        $this->get(route('admin.people.index', ['q' => 'Odong Nes']))->assertOk()
            ->assertSee('Odong Nes')->assertDontSee('Nakamatte Norah');
        $this->get(route('admin.people.index', ['q' => 'Nakamatte Norah', 'page' => 2]))
            ->assertRedirect(route('admin.people.index', ['q' => 'Nakamatte Norah']));
    }

    public function test_district_cards_are_sorted_searchable_and_paginated_ten_at_a_time(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Administrator'));
        $heavy = District::create(['name' => 'Heavy district']);
        for ($i = 1; $i <= 3; $i++) DistributionEvent::create(['name' => 'Heavy event '.$i, 'district_id' => $heavy->id]);
        for ($i = 1; $i <= 10; $i++) {
            $district = District::create(['name' => sprintf('District %02d', $i)]);
            DistributionEvent::create(['name' => 'Event '.$i, 'district_id' => $district->id]);
        }
        $recipient = Person::create(['full_name' => 'Heavy district recipient']);
        $recipient->distributionEvents()->attach(DistributionEvent::where('name', 'Heavy event 1')->value('id'));

        $first = $this->get(route('admin.distributions.index'))->assertOk()->assertSee('Heavy district');
        $groups = $first->viewData('districtGroups');
        $this->assertSame(11, $groups->total());
        $this->assertCount(10, $groups);
        $this->assertSame('Heavy district', $groups->first()['name']);
        $first->assertSee('admin-distribution-chip')->assertSee('View Recipients')->assertSee('Add New Distribution');
        $first->assertSee('data-district-id="'.$heavy->id.'"', false);
        $this->get(route('admin.people.index', ['district' => 'Heavy district']))->assertOk()->assertSee('Heavy district recipient');
        $this->get(route('admin.people.index', ['district' => 'District 10']))->assertOk()->assertDontSee('Heavy district recipient');
        $this->get(route('admin.distributions.index', ['page' => 2]))->assertOk()->assertSee('District 10');
        $this->get(route('admin.distributions.index', ['district' => 'district 10']))->assertOk()
            ->assertViewHas('districtGroups', fn ($rows) => $rows->total() === 1 && $rows->first()['name'] === 'District 10');
    }

    public function test_event_link_opens_all_people_seen_at_the_distribution(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Administrator'));
        $event = DistributionEvent::create(['name' => 'Test distribution']);
        $person = Person::create(['full_name' => 'Seen at event']);
        $person->assessments()->create(['distribution_event_id' => $event->id, 'status' => 'draft']);

        $this->get(route('admin.people.index', ['event_id' => $event->id]))->assertOk()
            ->assertSee('Seen at event')->assertSee('Test distribution');
        $this->get(route('admin.distributions.show', $event))->assertOk()->assertSee('Seen at event');
        $this->get(route('admin.distributions.show', $event))->assertSee('Add recipient to this distribution')->assertSee('event-recipient-create');
        $this->get(route('admin.people.index'))->assertOk()
            ->assertSee(route('admin.people.index', ['event_id' => $event->id]), false);
        $addPage = $this->get(route('admin.people.index', ['event_id' => $event->id, 'add' => 1]))->assertOk()->assertSee('id="person-create-dialog"', false);
        $this->assertMatchesRegularExpression('/<dialog[^>]*id="person-create-dialog"[^>]*\bopen\b/s', $addPage->getContent());
        $eventAddPage = $this->get(route('admin.distributions.show', [$event, 'add' => 1]))->assertOk();
        $this->assertMatchesRegularExpression('/<dialog[^>]*id="event-recipient-create"[^>]*\bopen\b/s', $eventAddPage->getContent());
    }

    public function test_old_registry_district_can_open_its_recipients(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Administrator'));
        $event = DistributionEvent::create(['name' => 'Old mission', 'status' => 'historical']);
        $event->legacy_table = 'old_mission';
        $event->save();
        $person = Person::create(['full_name' => 'Old mission recipient']);
        $person->assessments()->create(['distribution_event_id' => $event->id, 'status' => 'legacy_unverified']);
        $payload = ['distribution' => 'old_mission', 'district' => 'Kampala'];
        LegacySourceRecord::create(['source_key' => hash('sha256', 'old-district'), 'source_database' => 'fathersheart',
            'source_table' => 'distribution', 'source_row_id' => '1', 'checksum' => hash('sha256', json_encode($payload)),
            'raw_payload' => $payload, 'status' => 'staged']);

        $this->get(route('admin.distributions.index', ['district' => 'Kampala']))->assertOk()->assertSee('Old mission');
        $this->get(route('admin.people.index', ['district' => 'Kampala']))->assertOk()->assertSee('Old mission recipient');
    }

    public function test_shared_historical_distribution_keeps_district_recipient_lists_separate(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Administrator'));
        $kampala = District::create(['name' => 'Kampala']);
        $wakiso = District::create(['name' => 'Wakiso']);
        $event = DistributionEvent::create(['name' => 'Shared old mission', 'status' => 'historical']);
        $event->legacy_table = 'shared_old_mission';
        $event->save();
        foreach (['Kampala', 'Wakiso'] as $index => $name) {
            $payload = ['distribution' => 'shared_old_mission', 'district' => $name];
            LegacySourceRecord::create(['source_key' => hash('sha256', 'shared-'.$name), 'source_database' => 'fathersheart',
                'source_table' => 'distribution', 'source_row_id' => (string) $index, 'checksum' => hash('sha256', json_encode($payload)),
                'raw_payload' => $payload, 'status' => 'staged']);
        }
        Person::create(['full_name' => 'Kampala recipient'])->assessments()->create(['distribution_event_id' => $event->id, 'district_id' => $kampala->id, 'status' => 'legacy_unverified']);
        Person::create(['full_name' => 'Wakiso recipient'])->assessments()->create(['distribution_event_id' => $event->id, 'district_id' => $wakiso->id, 'status' => 'legacy_unverified']);

        $this->get(route('admin.people.index', ['district' => 'Kampala']))->assertOk()->assertSee('Kampala recipient')->assertDontSee('Wakiso recipient');
        $this->get(route('admin.people.index', ['district' => 'Wakiso']))->assertOk()->assertSee('Wakiso recipient')->assertDontSee('Kampala recipient');
        $this->get(route('admin.distributions.show', $event))->assertOk()->assertSee('Kampala recipient')->assertSee('Wakiso recipient');
    }

    public function test_recipient_modal_shows_legacy_cause_story_photos_and_saves_rating(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole('Super Administrator');
        $this->actingAs($admin);
        $person = Person::create(['full_name' => 'Story person']);
        $assessment = $person->assessments()->create(['status' => 'legacy_unverified', 'disability_story' => 'A detailed life story', 'back_measurement' => '40', 'salvation_status' => 'Discussed']);
        LegacySourceRecord::create(['source_key' => hash('sha256', 'story-person'), 'source_database' => 'fathersheart',
            'source_table' => 'old_people', 'source_row_id' => '1', 'checksum' => hash('sha256', 'old'),
            'raw_payload' => ['causeofdisability' => 'Historical illness', 'customanswer' => 'Mobility support requested'], 'status' => 'imported',
            'mapped_type' => 'assessment', 'mapped_id' => $assessment->id]);
        $photo = AssessmentPhoto::create(['assessment_id' => $assessment->id, 'uploaded_by' => $admin->id, 'kind' => 'before', 'path' => 'private/before.jpg']);

        $view = $this->get(route('admin.people.index'))->assertOk()->assertSee('Historical illness')
            ->assertSee('A detailed life story')->assertSee(route('admin.assessment-photos.show', $photo), false)
            ->assertSee('Assessment and mobility')->assertSee('Measurements')->assertSee('Visit notes and follow up')
            ->assertSee('Original historical questionnaire')->assertSee('Mobility support requested')->assertSee('Save rating')
            ->assertSee('data-person-view-tab="overview"', false)->assertSee('data-person-view-tab="assessment"', false)
            ->assertSee('data-person-view-tab="original"', false);
        $this->assertLessThan(strpos($view->getContent(), 'Recipient details'), strpos($view->getContent(), route('admin.assessment-photos.show', $photo)));
        $this->assertSame(1, substr_count($view->getContent(), 'Save rating'));
        $this->put(route('admin.people.assessment-rating.update', $person), ['assessment_id' => $assessment->id, 'story_rating' => 4])->assertRedirect();
        $this->assertDatabaseHas('assessments', ['id' => $assessment->id, 'story_rating' => 4, 'story_rated_by' => $admin->id]);
        $this->get(route('admin.people.index'))->assertOk()->assertSee('4/5')->assertSee('Rated');
        $person->assessments()->create(['status' => 'draft', 'disability_story' => 'A newer follow-up']);
        $this->get(route('admin.people.index'))->assertOk()->assertSee('4/5')->assertSee('Earlier assessment')->assertSee('An earlier assessment was rated');
        $this->put(route('admin.people.assessment-rating.update', $person), ['assessment_id' => $assessment->id, 'story_rating' => 6])->assertSessionHasErrors('story_rating');
        $this->assertSame(4, $assessment->fresh()->story_rating);
    }

    public function test_historical_assessment_can_be_reviewed_once_with_a_recorded_staff_note(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole('Super Administrator');
        $this->actingAs($admin);
        $person = Person::create(['full_name' => 'Historical person']);
        $assessment = $person->assessments()->create(['status' => 'legacy_unverified']);
        LegacySourceRecord::create(['source_key' => hash('sha256', 'historical-review'), 'source_database' => 'fathersheart',
            'source_table' => 'old_people', 'source_row_id' => '9', 'checksum' => hash('sha256', 'old'),
            'raw_payload' => ['fullname' => 'Historical person'], 'status' => 'imported',
            'mapped_type' => 'assessment', 'mapped_id' => $assessment->id]);

        $this->get(route('admin.people.index'))->assertOk()->assertSee('Verify old data');
        $person->assessments()->create(['status' => 'draft']);
        $this->get(route('admin.people.index'))->assertOk()->assertSee('Verify old data')->assertSee('An earlier historical record still needs a staff review.');
        $this->get(route('admin.assessments.show', $assessment))->assertOk()->assertSee('Verify historical record');
        $this->post(route('admin.assessments.verify-historical', $assessment), ['review_confirmed' => '1'])->assertSessionHasErrors('verification_note');
        $this->post(route('admin.assessments.verify-historical', $assessment), ['review_confirmed' => '1', 'verification_note' => 'Compared identity and answers with source.'])->assertRedirect();
        $this->assertDatabaseHas('assessments', ['id' => $assessment->id, 'legacy_verified_by' => $admin->id, 'legacy_verification_note' => 'Compared identity and answers with source.']);
        $this->assertNotNull($assessment->fresh()->legacy_verified_at);
        $this->get(route('admin.assessments.show', $assessment))->assertOk()->assertSee('Verified')->assertDontSee('Verify historical record');
        $this->get(route('admin.people.index'))->assertOk()->assertSee('Old data verified')->assertDontSee('Verify old data');
        $this->post(route('admin.assessments.verify-historical', $assessment), ['review_confirmed' => '1', 'verification_note' => 'Second review'])->assertSessionHasErrors('verification');

        $other = Person::create(['full_name' => 'Current person'])->assessments()->create(['status' => 'draft']);
        $this->post(route('admin.assessments.verify-historical', $other), ['review_confirmed' => '1', 'verification_note' => 'Review'])->assertNotFound();
        $viewer = User::factory()->create()->givePermissionTo(['access-admin', 'route-admin-assessments-show']);
        $this->actingAs($viewer)->post(route('admin.assessments.verify-historical', $assessment), ['review_confirmed' => '1', 'verification_note' => 'Review'])->assertForbidden();
    }

    public function test_rating_requires_its_own_permission_and_an_assessment_owned_by_the_person(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole('Super Administrator');
        $person = Person::create(['full_name' => 'First']);
        $other = Person::create(['full_name' => 'Second']);
        $assessment = $other->assessments()->create(['status' => 'draft']);
        $this->actingAs($admin)->put(route('admin.people.assessment-rating.update', $person), ['assessment_id' => $assessment->id, 'story_rating' => 5])->assertNotFound();

        $viewer = User::factory()->create()->givePermissionTo(['access-admin', 'route-admin-people-index', 'route-admin-assessments-show']);
        $this->actingAs($viewer)->get(route('admin.people.index'))->assertOk()->assertDontSee('Save rating');
        $this->put(route('admin.people.assessment-rating.update', $other), ['assessment_id' => $assessment->id, 'story_rating' => 5])->assertForbidden();
    }
}
