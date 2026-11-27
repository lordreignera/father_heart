<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\DistributionEvent;
use App\Models\Subcounty;
use App\Models\User;
use App\Models\Person;
use App\Models\LegacySourceRecord;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDistributionTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_create_and_view_an_event_without_creating_another_table(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('Super Administrator');
        $district = District::create(['name' => 'Test District']);
        $subcounty = Subcounty::create(['district_id' => $district->id, 'name' => 'Test Subcounty']);

        $this->actingAs($admin)->get(route('admin.distributions.create'))->assertOk();
        $this->actingAs($admin)->post(route('admin.distributions.store'), [
            'name' => 'Test Mobility Mission',
            'event_date' => '2026-11-13',
            'district_id' => $district->id,
            'subcounty_id' => $subcounty->id,
            'status' => 'planned',
        ])->assertRedirect();

        $event = DistributionEvent::firstOrFail();
        $this->assertDatabaseCount('distribution_events', 1);
        $this->assertNull($event->legacy_table);
        $this->actingAs($admin)->get(route('admin.distributions.index'))->assertOk()->assertSee('Test Mobility Mission');
        $this->actingAs($admin)->get(route('admin.distributions.show', $event))->assertOk()->assertSee('Test District');
    }

    public function test_event_modals_and_safe_deletion(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('Super Administrator');
        $event = DistributionEvent::create(['name' => 'Mission', 'status' => 'planned']);
        $this->actingAs($admin)->get(route('admin.distributions.index'))->assertOk()
            ->assertSee('event-create-dialog')->assertSee('event-view-'.$event->id)->assertSee('event-edit-'.$event->id)->assertSee('event-delete-'.$event->id);
        $person = Person::create(['full_name' => 'Recipient']);
        $person->assessments()->create(['distribution_event_id' => $event->id, 'status' => 'draft']);
        $this->actingAs($admin)->delete(route('admin.distributions.destroy', $event))->assertSessionHasErrors('event');
        $this->assertDatabaseHas('distribution_events', ['id' => $event->id]);
        $empty = DistributionEvent::create(['name' => 'Empty', 'status' => 'planned']);
        $empty->recipients()->attach($person);
        $this->actingAs($admin)->delete(route('admin.distributions.destroy', $empty))->assertSessionHasErrors('event');
        $empty->recipients()->detach($person);
        $this->actingAs(User::factory()->create())->delete(route('admin.distributions.destroy', $empty))->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.distributions.destroy', $empty))->assertRedirect(route('admin.distributions.index'));
        $this->assertDatabaseMissing('distribution_events', ['id' => $empty->id]);
    }

    public function test_historical_values_are_separate_unverified_and_require_people_access(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole('Super Administrator');
        $event = DistributionEvent::create(['name' => 'Historical mission', 'status' => 'historical']);
        $person = Person::create(['full_name' => 'Example recipient']);
        $assessment = $person->assessments()->create(['distribution_event_id' => $event->id, 'status' => 'legacy_unverified', 'device_requested' => 'Cane']);
        LegacySourceRecord::create(['source_key' => hash('sha256', 'mission'), 'source_database' => 'fathersheart', 'source_table' => 'old_mission', 'source_row_id' => '1',
            'checksum' => hash('sha256', 'original'), 'raw_payload' => ['givemobility' => 'gen2_m_17', 'date' => '08/10/2020', 'followup' => '1'], 'status' => 'imported', 'mapped_type' => 'assessment', 'mapped_id' => $assessment->id]);
        $this->actingAs($admin)->get(route('admin.distributions.show', $event))->assertOk()
            ->assertSee('Assessments done')->assertSee('Old device entries')->assertSee('Follow-up flagged')
            ->assertSee('Device considered')->assertSee('gen2_m_17')->assertSee('Old follow-up: Yes')
            ->assertSee('08/10/2020')
            ->assertSee('person-view-'.$person->id)->assertSee('Recipient and assessment at this distribution')
            ->assertSee('data-dialog-tab="overview"', false)->assertSee('data-dialog-tab="assessment"', false)
            ->assertDontSee('href="'.route('admin.people.show', $person).'"', false)
            ->assertViewHas('reportedDeviceCount', 1)->assertViewHas('followUpCount', 1);
        $this->get(route('admin.distributions.show', [$event, 'filter' => 'old_device']))->assertOk()
            ->assertViewHas('recipients', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $person->id);
        $assessmentOnly = User::factory()->create()->givePermissionTo(['access-admin', 'route-admin-distributions-show', 'route-admin-assessments-show']);
        $this->actingAs($assessmentOnly)->get(route('admin.distributions.show', $event))->assertOk()
            ->assertSee('View assessment')->assertDontSee('Open recipient')->assertDontSee('Phone number');
        $limited = User::factory()->create()->givePermissionTo(['access-admin', 'route-admin-distributions-show']);
        $response = $this->actingAs($limited)->get(route('admin.distributions.show', $event))->assertOk()
            ->assertDontSee('Old device entries')->assertDontSee('gen2_m_17')->assertDontSee('08/10/2020')
            ->assertDontSee(route('admin.assessments.show', $assessment));
        $this->get(route('admin.distributions.show', [$event, 'filter' => 'old_device']))->assertForbidden();
        $this->assertNull($response->viewData('eventAssessmentByPerson'));
        $this->assertSame('Cane', $assessment->fresh()->device_requested);
        $this->assertNull($assessment->fresh()->assessed_on);
    }

    public function test_event_assessments_remain_accessible_across_pages(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole('Super Administrator');
        $event = DistributionEvent::create(['name' => 'Large event', 'status' => 'historical']);
        for ($i = 1; $i <= 26; $i++) {
            $person = Person::create(['full_name' => 'Person '.$i]);
            $assessment = $person->assessments()->create(['distribution_event_id' => $event->id, 'status' => 'legacy_unverified']);
            LegacySourceRecord::create(['source_key' => hash('sha256', 'row-'.$i), 'source_database' => 'fathersheart', 'source_table' => 'mission', 'source_row_id' => (string) $i,
                'checksum' => hash('sha256', 'original-'.$i), 'raw_payload' => ['givemobility' => 'Device '.$i, 'date' => '08/10/2020'], 'status' => 'imported', 'mapped_type' => 'assessment', 'mapped_id' => $assessment->id]);
        }
        $this->actingAs($admin)->get(route('admin.distributions.show', $event))->assertOk()
            ->assertViewHas('recipients', fn ($rows) => $rows->total() === 26 && $rows->count() === 25);
        $this->get(route('admin.distributions.show', [$event, 'page' => 2]))->assertOk()
            ->assertViewHas('recipients', fn ($rows) => $rows->total() === 26 && $rows->count() === 1)
            ->assertViewHas('eventAssessmentByPerson', fn ($rows) => $rows->count() === 26);
    }

    public function test_distribution_combines_each_recipient_once_and_searches_the_full_event(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole('Super Administrator');
        $event = DistributionEvent::create(['name' => 'Combined event', 'status' => 'active']);
        $elsewhere = DistributionEvent::create(['name' => 'Another event', 'status' => 'active']);
        $norah = Person::create(['full_name' => 'Nakamatte Norah', 'phone' => '0700123456']);
        $other = Person::create(['full_name' => 'Other recipient']);
        $event->recipients()->attach([$norah->id, $other->id]);
        $norah->assessments()->create(['distribution_event_id' => $event->id, 'status' => 'draft']);
        $norah->assessments()->create(['distribution_event_id' => $event->id, 'status' => 'waitlisted', 'disability_story' => 'Story from this distribution']);
        $norah->assessments()->create(['distribution_event_id' => $elsewhere->id, 'status' => 'draft', 'disability_story' => 'Story from another distribution']);

        $this->actingAs($admin)->get(route('admin.distributions.show', $event))->assertOk()
            ->assertViewHas('recipients', fn ($rows) => $rows->total() === 2 && $rows->count() === 2 && $rows->firstWhere('id', $norah->id)->event_assessments_count === 2)
            ->assertViewHas('followUpCount', 1)->assertViewHas('assessmentsDoneCount', 1);
        $this->get(route('admin.distributions.show', [$event, 'q' => 'Norah Nakamatte']))->assertOk()
            ->assertViewHas('recipients', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $norah->id)
            ->assertSee('Showing 1 recipient')
            ->assertSee('Story from this distribution')->assertDontSee('Story from another distribution');
        $this->get(route('admin.distributions.show', [$event, 'filter' => 'follow_up']))->assertOk()
            ->assertViewHas('recipients', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $norah->id)
            ->assertSee('flagged for follow-up');
        $this->get(route('admin.distributions.show', [$event, 'filter' => 'old_device']))->assertOk()
            ->assertViewHas('recipients', fn ($rows) => $rows->total() === 0);
    }

    public function test_bulk_historical_validation_only_updates_pending_records_in_one_distribution(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole('Super Administrator');
        $event = DistributionEvent::create(['name' => 'Review event', 'status' => 'historical']);
        $elsewhere = DistributionEvent::create(['name' => 'Other event', 'status' => 'historical']);
        $person = Person::create(['full_name' => 'Review recipient']);
        $pending = collect();

        foreach ([
            ['event' => $event, 'status' => 'pending'],
            ['event' => $event, 'status' => 'pending'],
            ['event' => $event, 'status' => 'verified'],
            ['event' => $elsewhere, 'status' => 'pending'],
        ] as $index => $row) {
            $assessment = $person->assessments()->create([
                'distribution_event_id' => $row['event']->id,
                'status' => 'legacy_unverified',
                'legacy_verified_at' => $row['status'] === 'verified' ? now()->subDay() : null,
                'legacy_verified_by' => $row['status'] === 'verified' ? $admin->id : null,
                'legacy_verification_note' => $row['status'] === 'verified' ? 'Earlier individual review' : null,
            ]);
            LegacySourceRecord::create([
                'source_key' => hash('sha256', 'bulk-review-'.$index),
                'source_database' => 'fathersheart',
                'source_table' => 'old_mission',
                'source_row_id' => (string) ($index + 1),
                'checksum' => hash('sha256', 'bulk-source-'.$index),
                'raw_payload' => ['name' => 'Review recipient'],
                'status' => 'imported',
                'mapped_type' => 'assessment',
                'mapped_id' => $assessment->id,
            ]);
            if ($row['status'] === 'pending') $pending->push($assessment);
            else $verified = $assessment;
        }
        $modern = $person->assessments()->create(['distribution_event_id' => $event->id, 'status' => 'draft']);

        $this->actingAs($admin)->get(route('admin.distributions.show', $event))->assertOk()
            ->assertSee('Validate all 2 pending old records')
            ->assertViewHas('pendingHistoricalCount', 2)
            ->assertViewHas('verifiedHistoricalCount', 1);

        $url = route('admin.distributions.verify-historical', $event);
        $this->post($url, ['expected_pending_count' => 2, 'review_confirmed' => '1'])->assertSessionHasErrors('verification_note');
        $this->post($url, ['expected_pending_count' => 1, 'review_confirmed' => '1', 'verification_note' => 'Checked source entries.'])
            ->assertSessionHasErrors('verification');
        $this->assertNull($pending[0]->fresh()->legacy_verified_at);

        $bulkOnly = User::factory()->create()->givePermissionTo(['access-admin', 'route-admin-distributions-verify-historical']);
        $this->actingAs($bulkOnly)->post($url, ['expected_pending_count' => 2, 'review_confirmed' => '1', 'verification_note' => 'Checked source entries.'])
            ->assertForbidden();

        $this->actingAs($admin)->post($url, ['expected_pending_count' => 2, 'review_confirmed' => '1', 'verification_note' => 'Checked source entries.'])
            ->assertRedirect(route('admin.distributions.show', $event));
        $this->assertDatabaseHas('assessments', ['id' => $pending[0]->id, 'legacy_verified_by' => $admin->id, 'legacy_verification_note' => 'Checked source entries.']);
        $this->assertDatabaseHas('assessments', ['id' => $pending[1]->id, 'legacy_verified_by' => $admin->id, 'legacy_verification_note' => 'Checked source entries.']);
        $this->assertDatabaseHas('assessments', ['id' => $verified->id, 'legacy_verification_note' => 'Earlier individual review']);
        $this->assertNull($pending[2]->fresh()->legacy_verified_at);
        $this->assertNull($modern->fresh()->legacy_verified_at);
        $this->get(route('admin.distributions.show', $event))->assertOk()
            ->assertSee('All old assessment records validated')
            ->assertViewHas('pendingHistoricalCount', 0);
    }
}
