<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Organization;
use App\Models\SpecialEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationHomepageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function organization(string $name, string $slug, array $attributes = []): Organization
    {
        return Organization::create($attributes + [
            'name' => $name,
            'slug' => $slug,
            'is_active' => true,
            'accent_color' => '#245744',
        ]);
    }

    public function test_homepage_lists_upcoming_events_and_links_to_logging_for_each_event(): void
    {
        $org = $this->organization('Quiet Corner', 'quiet-corner');
        $location = Location::create(['organization_id' => $org->id, 'name' => 'Saddle Ridge', 'slug' => 'saddle-ridge', 'is_active' => true]);

        $upcoming = SpecialEvent::create(['organization_id' => $org->id, 'name' => 'Spring Workday', 'starts_on' => today()->addDays(5), 'is_active' => true]);
        $upcoming->locations()->attach($location);
        SpecialEvent::create(['organization_id' => $org->id, 'name' => 'Last Year Cleanup', 'starts_on' => today()->subMonths(8), 'is_active' => true]);
        SpecialEvent::create(['organization_id' => $org->id, 'name' => 'Hidden Event', 'starts_on' => today()->addDays(3), 'is_active' => false]);

        $this->get('/quiet-corner')
            ->assertOk()
            ->assertSee('Spring Workday')
            ->assertSee('Saddle Ridge')
            ->assertSee('/quiet-corner/log-hours?event='.$upcoming->id, false)
            ->assertDontSee('Last Year Cleanup')
            ->assertDontSee('Hidden Event');
    }

    public function test_homepage_shows_an_event_still_running_today(): void
    {
        $org = $this->organization('Quiet Corner', 'quiet-corner');
        SpecialEvent::create([
            'organization_id' => $org->id, 'name' => 'Multi-day Trail Week',
            'starts_on' => today()->subDays(2), 'ends_on' => today()->addDay(), 'is_active' => true,
        ]);

        $this->get('/quiet-corner')->assertOk()->assertSee('Multi-day Trail Week');
    }

    public function test_homepage_shows_empty_state_without_events(): void
    {
        $this->organization('Quiet Corner', 'quiet-corner');

        $this->get('/quiet-corner')
            ->assertOk()
            ->assertSee('No upcoming events are scheduled right now');
    }

    public function test_homepage_links_parent_and_active_child_organizations(): void
    {
        $parent = $this->organization('Parent Club', 'parent-club');
        $child = $this->organization('Trail Crew North', 'trail-crew-north', ['parent_organization_id' => $parent->id]);
        $this->organization('Closed Crew', 'closed-crew', ['parent_organization_id' => $parent->id, 'is_active' => false]);

        $this->get('/parent-club')
            ->assertOk()
            ->assertSee('Groups in Parent Club')
            ->assertSee('/trail-crew-north', false)
            ->assertSee('Trail Crew North')
            ->assertDontSee('Closed Crew');

        $this->get('/trail-crew-north')
            ->assertOk()
            ->assertSee('Part of')
            ->assertSee('/parent-club', false)
            ->assertSee('Parent Club');
    }

    public function test_homepage_hides_inactive_organizations_and_the_log_form_is_on_its_own_page(): void
    {
        $this->organization('Closed Org', 'closed-org', ['is_active' => false]);
        $this->get('/closed-org')->assertNotFound();

        $org = $this->organization('Quiet Corner', 'quiet-corner');
        $this->get('/quiet-corner')->assertOk()->assertSee('/quiet-corner/log-hours', false);
        $this->get('/quiet-corner/log-hours')->assertOk()->assertSee('Submit Hours');
    }

    public function test_search_results_open_the_organization_homepage(): void
    {
        $this->organization('Quiet Corner', 'quiet-corner');

        $this->get('/?q=Quiet', ['HX-Request' => 'true'])
            ->assertOk()
            ->assertSee('href="'.url('/quiet-corner').'"', false)
            ->assertDontSee('/quiet-corner/log-hours', false);
    }

    public function test_org_header_links_to_homepage_and_log_form(): void
    {
        $this->organization('Quiet Corner', 'quiet-corner');

        $this->get('/quiet-corner/log-hours')
            ->assertOk()
            ->assertSee('aria-label="Organization"', false)
            ->assertSee('href="'.url('/quiet-corner').'"', false);
    }

    public function test_locations_on_the_homepage_open_the_form_with_that_location_selected(): void
    {
        $org = $this->organization('Quiet Corner', 'quiet-corner');
        $saddle = Location::create(['organization_id' => $org->id, 'name' => 'Saddle Ridge', 'slug' => 'saddle-ridge', 'is_active' => true, 'description' => 'Main trailhead']);
        $pine = Location::create(['organization_id' => $org->id, 'name' => 'Pine Hollow', 'slug' => 'pine-hollow', 'is_active' => true]);

        $this->get('/quiet-corner')
            ->assertOk()
            ->assertSee('/quiet-corner/log-hours?location='.$saddle->id, false)
            ->assertSee('/quiet-corner/log-hours?location='.$pine->id, false)
            ->assertSee('Main trailhead');

        $this->get('/quiet-corner/log-hours?location='.$pine->id)
            ->assertOk()
            ->assertSee('<option value="'.$pine->id.'" selected', false)
            ->assertDontSee('<option value="'.$saddle->id.'" selected', false);
    }

    public function test_unknown_or_foreign_location_in_the_link_is_ignored(): void
    {
        $org = $this->organization('Quiet Corner', 'quiet-corner');
        $other = $this->organization('Other Club', 'other-club');
        $foreign = Location::create(['organization_id' => $other->id, 'name' => 'Elsewhere', 'slug' => 'elsewhere', 'is_active' => true]);
        Location::create(['organization_id' => $org->id, 'name' => 'Local', 'slug' => 'local', 'is_active' => true]);

        $this->get('/quiet-corner/log-hours?location='.$foreign->id)
            ->assertOk()
            ->assertDontSee('<option value="'.$foreign->id.'" selected', false);
        $this->get('/quiet-corner/log-hours?location=not-a-number')->assertOk();
    }
}
