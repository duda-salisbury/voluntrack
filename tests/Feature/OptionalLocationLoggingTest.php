<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Organization;
use App\Models\SpecialEvent;
use App\Models\VolunteerEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OptionalLocationLoggingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function organization(): Organization
    {
        return Organization::create(['name' => 'Quiet Corner', 'slug' => 'quiet-corner', 'is_active' => true, 'accent_color' => '#245744']);
    }

    public function test_hours_can_be_logged_without_a_location(): void
    {
        $org = $this->organization();
        Location::create(['organization_id' => $org->id, 'name' => 'Saddle Ridge', 'slug' => 'saddle-ridge', 'is_active' => true]);

        $response = $this->post('/quiet-corner/hours', [
            'volunteered_at' => today()->toDateString(),
            'duration_hours' => 2,
            'duration_minutes' => 30,
            'location_id' => '',
            'name' => 'Pat',
        ]);

        $response->assertRedirect(route('org.hours.success', $org))->assertSessionHasNoErrors();
        $entry = VolunteerEntry::sole();
        $this->assertNull($entry->location_id);
        $this->assertEquals(2.5, (float) $entry->hours);

        $this->followingRedirects()->get(route('org.hours.success', $org))
            ->assertOk()->assertSee('No location');
    }

    public function test_location_is_still_validated_when_provided(): void
    {
        $org = $this->organization();
        $other = Organization::create(['name' => 'Other', 'slug' => 'other', 'is_active' => true, 'accent_color' => '#245744']);
        $foreign = Location::create(['organization_id' => $other->id, 'name' => 'Elsewhere', 'slug' => 'elsewhere', 'is_active' => true]);

        $this->from('/quiet-corner/log-hours')->post('/quiet-corner/hours', [
            'volunteered_at' => today()->toDateString(),
            'duration_hours' => 1,
            'location_id' => $foreign->id,
        ])->assertSessionHasErrors('location_id');

        $this->assertSame(0, VolunteerEntry::count());
    }

    public function test_event_with_assigned_locations_can_be_logged_without_a_location(): void
    {
        $org = $this->organization();
        $location = Location::create(['organization_id' => $org->id, 'name' => 'Saddle Ridge', 'slug' => 'saddle-ridge', 'is_active' => true]);
        $event = SpecialEvent::create(['organization_id' => $org->id, 'name' => 'Workday', 'starts_on' => today(), 'is_active' => true]);
        $event->locations()->attach($location);

        $this->post('/quiet-corner/hours', [
            'volunteered_at' => today()->toDateString(),
            'duration_hours' => 1,
            'special_event_id' => $event->id,
        ])->assertSessionHasNoErrors();

        $this->assertNull(VolunteerEntry::sole()->location_id);
    }

    public function test_form_marks_location_optional(): void
    {
        $org = $this->organization();
        Location::create(['organization_id' => $org->id, 'name' => 'Saddle Ridge', 'slug' => 'saddle-ridge', 'is_active' => true]);

        $this->get('/quiet-corner/log-hours')
            ->assertOk()
            ->assertSee('for="location_id" class="form-label">Location <span class="text-muted fw-normal">(optional)</span>', false)
            ->assertDontSee('name="location_id" id="location_id" class="form-select is-invalid', false);
    }
}
