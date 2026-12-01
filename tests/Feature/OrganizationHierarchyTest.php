<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Location;
use App\Models\Organization;
use App\Models\User;
use App\Models\VolunteerEntry;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationHierarchyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function organization(string $slug): Organization
    {
        return Organization::create(['name' => ucfirst($slug), 'slug' => $slug, 'is_active' => true, 'accent_color' => '#245744']);
    }

    private function entry(Organization $organization, Location $location, float $hours, array $attributes = []): VolunteerEntry
    {
        return VolunteerEntry::create($attributes + [
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'volunteered_at' => today()->toDateString(),
            'hours' => $hours,
        ]);
    }

    public function test_standalone_hierarchy_is_additive_and_only_platform_admins_can_change_it(): void
    {
        $parent = $this->organization('parent');
        $child = $this->organization('child');
        $location = Location::create(['organization_id' => $child->id, 'name' => 'Local park', 'slug' => 'local-park', 'is_active' => true]);
        $entry = $this->entry($child, $location, 3);
        $this->assertNull($parent->parent_organization_id);
        $this->assertFalse($parent->allow_parent_reporting);
        $ordinaryAdmin = User::factory()->create();
        $ordinaryAdmin->organizations()->attach($parent, ['role' => 'admin']);
        $this->actingAs($ordinaryAdmin)->post(route('account.organizations.switch', $parent));

        $this->get(route('admin.reports.consolidated'))
            ->assertOk()->assertViewHas('summary', fn ($summary) => $summary['total_hours'] === 0.0)
            ->assertDontSee('Child');
        $this->actingAs($ordinaryAdmin)->put(route('admin.organizations.hierarchy.update', $child), [
            'parent_organization_id' => $parent->id,
            'allow_parent_reporting' => 1,
        ])->assertForbidden();
        $this->patch(route('admin.organizations.children.reporting', [$parent, $child]), [
            'allow_parent_reporting' => 1,
        ])->assertForbidden();

        $platformAdmin = User::factory()->create(['is_platform_admin' => true]);
        $this->actingAs($platformAdmin)->post(route('account.platform'));
        $this->put(route('admin.organizations.hierarchy.update', $child), ['parent_organization_id' => $parent->id])
            ->assertRedirect(route('admin.organizations.show', $child));
        $child->refresh();
        $this->assertSame($parent->id, $child->parent_organization_id);
        $this->assertFalse($child->allow_parent_reporting);
        $this->assertSame($location->id, $entry->fresh()->location_id);
        $this->assertSame($child->id, $entry->fresh()->organization_id);
        $this->assertDatabaseMissing('organization_user', ['organization_id' => $parent->id, 'user_id' => $platformAdmin->id]);
        $this->assertDatabaseHas('audit_events', ['event_type' => 'organization.hierarchy_updated', 'actor_id' => $platformAdmin->id, 'organization_id' => $child->id]);
    }

    public function test_hierarchy_management_rejects_self_and_indirect_cycles_and_supports_detachment(): void
    {
        $root = $this->organization('root');
        $middle = $this->organization('middle');
        $leaf = $this->organization('leaf');
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $this->actingAs($admin);

        $this->put(route('admin.organizations.hierarchy.update', $root), ['parent_organization_id' => $root->id])
            ->assertSessionHasErrors('parent_organization_id');
        $this->put(route('admin.organizations.hierarchy.update', $middle), ['parent_organization_id' => $root->id])
            ->assertSessionHasNoErrors();
        $this->put(route('admin.organizations.hierarchy.update', $leaf), ['parent_organization_id' => $middle->id, 'allow_parent_reporting' => 1])
            ->assertSessionHasNoErrors();
        $this->put(route('admin.organizations.hierarchy.update', $root), ['parent_organization_id' => $leaf->id])
            ->assertSessionHasErrors('parent_organization_id');
        $this->put(route('admin.organizations.hierarchy.update', $leaf), ['parent_organization_id' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($leaf->fresh()->parent_organization_id);
        $this->assertFalse($leaf->fresh()->allow_parent_reporting);
        $this->assertSame([$middle->id], $root->fresh()->descendants()->modelKeys());
        $this->get(route('admin.organizations.show', $root))->assertOk()->assertSee('Middle')->assertSee('None — standalone organization');
    }

    public function test_consolidated_reports_require_every_reporting_link_and_count_original_entries_once(): void
    {
        $root = $this->organization('root');
        $chapter = $this->organization('chapter');
        $local = $this->organization('local');
        $unrelated = $this->organization('unrelated');
        $locations = [];
        foreach ([$root, $chapter, $local, $unrelated] as $organization) {
            $locations[$organization->id] = Location::create([
                'organization_id' => $organization->id, 'name' => $organization->name.' park',
                'slug' => $organization->slug.'-park', 'is_active' => true,
            ]);
        }
        $this->entry($root, $locations[$root->id], 2, ['name' => 'Root volunteer']);
        $this->entry($chapter, $locations[$chapter->id], 8, ['is_group_total' => true, 'participant_count' => 5]);
        $this->entry($local, $locations[$local->id], 3, ['name' => 'Local volunteer']);
        $this->entry($unrelated, $locations[$unrelated->id], 100, ['name' => 'Unrelated volunteer']);
        $this->entry($chapter, $locations[$chapter->id], 50, ['name' => 'Old chapter contribution', 'volunteered_at' => today()->subDays(40)->toDateString()]);

        $root->update(['parent_organization_id' => null]);
        $chapter->update(['parent_organization_id' => $root->id, 'allow_parent_reporting' => true]);
        $local->update(['parent_organization_id' => $chapter->id, 'allow_parent_reporting' => false]);
        $admin = User::factory()->create();
        $admin->organizations()->attach($root, ['role' => 'admin']);
        $this->actingAs($admin)->post(route('account.organizations.switch', $root));

        $this->get(route('admin.reports.consolidated', [
            'date_from' => today()->toDateString(),
            'date_to' => today()->toDateString(),
        ]))
            ->assertOk()->assertViewHas('summary', fn ($summary) => $summary['total_hours'] === 10.0 && $summary['submissions'] === 2)
            ->assertSee('10.0')->assertSee('2.0')->assertSee('8.0')
            ->assertSee('Root')->assertSee('Chapter')->assertDontSee('Local')->assertDontSee('Unrelated')
            ->assertDontSee('Old chapter contribution')->assertSee('Reported participations');
        $this->get(route('admin.entries.edit', VolunteerEntry::where('organization_id', $chapter->id)->firstOrFail()))
            ->assertForbidden();
        $this->get(route('admin.reports.consolidated', [
            'date_from' => today()->subDays(45)->toDateString(),
            'date_to' => today()->subDays(30)->toDateString(),
        ]))->assertOk()->assertViewHas('summary', fn ($summary) => $summary['total_hours'] === 50.0 && $summary['submissions'] === 1);

        $local->update(['allow_parent_reporting' => true]);
        $this->get(route('admin.reports.consolidated'))->assertOk()
            ->assertViewHas('summary', fn ($summary) => $summary['total_hours'] === 13.0 && $summary['submissions'] === 3)
            ->assertSee('13.0')->assertSee('Local')->assertDontSee('Unrelated');
        $this->assertSame(1, VolunteerEntry::where('organization_id', $chapter->id)->where('is_group_total', true)->count());
    }

    public function test_soft_archiving_parent_preserves_children_and_hard_deletion_is_restricted(): void
    {
        $parent = $this->organization('parent');
        $child = $this->organization('child');
        $location = Location::create(['organization_id' => $child->id, 'name' => 'Park', 'slug' => 'park', 'is_active' => true]);
        $entry = $this->entry($child, $location, 4);
        $child->update(['parent_organization_id' => $parent->id, 'allow_parent_reporting' => true]);
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $this->actingAs($admin)->delete(route('admin.organizations.destroy', $parent))->assertRedirect();

        $this->assertSoftDeleted($parent);
        $this->assertSame($parent->id, $child->fresh()->parent_organization_id);
        $this->assertTrue($child->fresh()->allow_parent_reporting);
        $this->assertSame($child->id, $entry->fresh()->organization_id);
        try {
            $parent->forceDelete();
            $this->fail('A parent organization with children must not be hard-deleted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('organizations', ['id' => $child->id, 'parent_organization_id' => $parent->id]);
        }
    }
}
