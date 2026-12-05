<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Auth\Notifications\ResetPassword;
use Tests\TestCase;

class AdminPasswordResetResendTest extends TestCase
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

    private function useOrganization(User $admin, Organization $organization): void
    {
        $this->actingAs($admin)->post(route('account.organizations.switch', $organization))->assertRedirect(route('admin.overview'));
    }

    public function test_org_admin_can_resend_a_reset_email_to_a_member_of_their_organization(): void
    {
        Notification::fake();
        $org = $this->organization('alpha');
        $admin = User::factory()->create();
        $admin->organizations()->attach($org, ['role' => 'admin']);
        $volunteer = User::factory()->create(['email' => 'vol@example.test']);
        $volunteer->organizations()->attach($org, ['role' => 'volunteer']);

        $this->useOrganization($admin, $org);
        $this->post(route('admin.users.password-reset', $volunteer))
            ->assertRedirect()
            ->assertSessionHas('success');

        Notification::assertSentTo($volunteer, ResetPassword::class);
        $this->assertDatabaseHas('audit_events', ['event_type' => 'account.password_reset_sent', 'actor_id' => $admin->id, 'subject_user_id' => $volunteer->id]);
    }

    public function test_admin_cannot_send_to_someone_outside_their_organization(): void
    {
        Notification::fake();
        $org = $this->organization('alpha');
        $other = $this->organization('beta');
        $admin = User::factory()->create();
        $admin->organizations()->attach($org, ['role' => 'admin']);
        $outsider = User::factory()->create();
        $outsider->organizations()->attach($other, ['role' => 'volunteer']);

        $this->useOrganization($admin, $org);
        $this->post(route('admin.users.password-reset', $outsider))->assertNotFound();

        Notification::assertNothingSent();
    }

    public function test_volunteers_cannot_resend_reset_emails(): void
    {
        Notification::fake();
        $org = $this->organization('alpha');
        $volunteer = User::factory()->create();
        $volunteer->organizations()->attach($org, ['role' => 'volunteer']);
        $target = User::factory()->create();
        $target->organizations()->attach($org, ['role' => 'volunteer']);

        $this->actingAs($volunteer)->post(route('admin.users.password-reset', $target))->assertForbidden();
        Notification::assertNothingSent();
    }

    public function test_index_offers_resend_for_members_but_not_for_the_admin_themselves(): void
    {
        $org = $this->organization('alpha');
        $admin = User::factory()->create(['name' => 'Ada Admin']);
        $admin->organizations()->attach($org, ['role' => 'admin']);
        $volunteer = User::factory()->create(['name' => 'Vic Volunteer']);
        $volunteer->organizations()->attach($org, ['role' => 'volunteer']);

        $this->useOrganization($admin, $org);
        $this->get(route('admin.users.index'))->assertOk()
            ->assertSee(route('admin.users.password-reset', $volunteer), false)
            ->assertDontSee(route('admin.users.password-reset', $admin), false);
    }
}
