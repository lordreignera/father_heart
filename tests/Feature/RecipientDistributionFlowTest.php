<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\DistributionEvent;
use App\Models\Person;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecipientDistributionFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_recipient_can_be_linked_to_an_event_before_assessment_and_filtered_by_event(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('Super Administrator');
        $district = District::create(['name' => 'Kampala Test']);
        $event = DistributionEvent::create(['name' => 'Test mission', 'district_id' => $district->id]);

        $this->actingAs($admin)->post(route('admin.people.store'), ['full_name' => 'Mary Example', 'event_id' => $event->id])->assertRedirect();
        $person = Person::firstOrFail();
        $this->assertDatabaseHas('distribution_event_person', ['person_id' => $person->id, 'distribution_event_id' => $event->id, 'assigned_directly' => true]);
        $this->get(route('admin.people.index', ['event_id' => $event->id]))->assertOk()
            ->assertSee('Mary Example')->assertSee('Kampala Test')->assertSee('Test mission')->assertSee('Not yet assessed');
        $this->get(route('admin.assessments.create', ['person_id' => $person->id]))->assertOk()
            ->assertSee('value="'.$event->id.'" selected', false);
        $this->get(route('admin.distributions.show', $event))->assertOk()->assertSee('Recipients at this event')->assertSee('Mary Example');
        $csv = $this->get(route('admin.people.export', ['event_id' => $event->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Mary Example', $csv);
        $this->assertStringContainsString('Kampala Test', $csv);
        $this->delete(route('admin.people.distributions.destroy', [$person, $event]))->assertRedirect();
        $this->assertDatabaseMissing('distribution_event_person', ['person_id' => $person->id, 'distribution_event_id' => $event->id]);
        $this->post(route('admin.people.distributions.store', $person), ['event_id' => $event->id])->assertRedirect();

        $unprivileged = User::factory()->create()->givePermissionTo(['access-admin', 'route-admin-people-show']);
        $this->actingAs($unprivileged)->post(route('admin.people.distributions.store', $person), ['event_id' => $event->id])->assertForbidden();
    }

    public function test_follow_up_requires_no_device_confirmation_and_assessment_links_its_event(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('Super Administrator');
        $person = Person::create(['full_name' => 'John Example']);
        $event = DistributionEvent::create(['name' => 'Second mission']);
        $base = ['person_id' => $person->id, 'status' => 'draft', 'registration_complete' => 0,
            'assessment_complete' => 0, 'safety_lesson_received' => 0, 'therapy_received' => 0, 'released_to_go' => 0];

        $this->actingAs($admin)->post(route('admin.assessments.store'), $base)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('admin.assessments.store'), $base + ['distribution_event_id' => $event->id])->assertSessionHasErrors('followup_confirmed');
        $this->assertSame(1, $person->assessments()->count());
        $this->get(route('admin.assessments.create', ['person_id' => $person->id]))->assertOk()->assertSee('Follow-up assessment')->assertSee('followup_confirmed', false);
        $this->post(route('admin.assessments.store'), $base + ['distribution_event_id' => $event->id, 'followup_confirmed' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, $person->assessments()->count());
        $this->assertDatabaseHas('assessments', ['person_id' => $person->id, 'followup_reason' => 'no_device_received', 'distribution_event_id' => $event->id]);
        $this->assertDatabaseHas('distribution_event_person', ['person_id' => $person->id, 'distribution_event_id' => $event->id]);
        $this->delete(route('admin.people.distributions.destroy', [$person, $event]))->assertSessionHasErrors('event_id');
        $this->assertDatabaseHas('distribution_event_person', ['person_id' => $person->id, 'distribution_event_id' => $event->id]);
    }
}
