<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function organization(string $slug = 'quiet-corner'): Organization
    {
        return Organization::create(['name' => 'Quiet Corner', 'slug' => $slug, 'is_active' => true, 'accent_color' => '#245744']);
    }

    private function unverifiedVolunteer(Organization $org): User
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $user->organizations()->attach($org, ['role' => 'volunteer']);
        return $user;
    }

    private function signedVerificationUrl(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);
    }

    public function test_self_registration_sends_a_confirmation_email_and_starts_unverified(): void
    {
        Notification::fake();
        $org = $this->organization();

        $this->post('/quiet-corner/account/register', [
            'name' => 'New Volunteer',
            'email' => 'new@example.test',
            'password' => 'long-enough-password',
            'password_confirmation' => 'long-enough-password',
        ])->assertRedirect();

        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_signed_link_confirms_the_address_without_requiring_sign_in(): void
    {
        $org = $this->organization();
        $user = $this->unverifiedVolunteer($org);

        $this->get($this->signedVerificationUrl($user))
            ->assertOk()
            ->assertSee('Your email is confirmed');

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseHas('audit_events', ['event_type' => 'account.email_verified', 'subject_user_id' => $user->id]);
    }

    public function test_tampered_or_unsigned_links_are_rejected(): void
    {
        $org = $this->organization();
        $user = $this->unverifiedVolunteer($org);

        $this->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->email)]))->assertForbidden();
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => 'wrong']))->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_account_pages_show_a_non_blocking_reminder_until_confirmed(): void
    {
        $org = $this->organization();
        $user = $this->unverifiedVolunteer($org);

        $this->actingAs($user)->get('/quiet-corner/account/history')
            ->assertOk()
            ->assertSee('Confirm your email')
            ->assertSee(route('verification.send'), false);

        $user->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($user->fresh())->get('/quiet-corner/account/history')
            ->assertOk()
            ->assertDontSee('Confirm your email');
    }

    public function test_unverified_volunteers_can_still_log_hours_and_sign_in(): void
    {
        $org = $this->organization();
        $user = $this->unverifiedVolunteer($org);

        $this->actingAs($user)->get('/quiet-corner/log-hours')->assertOk();
        $this->actingAs($user)->get('/quiet-corner/account/history')->assertOk();
    }

    public function test_resend_sends_a_new_link_and_is_a_no_op_once_confirmed(): void
    {
        Notification::fake();
        $org = $this->organization();
        $user = $this->unverifiedVolunteer($org);

        $this->actingAs($user)->post(route('verification.send'))->assertSessionHas('success');
        Notification::assertSentTo($user, VerifyEmail::class);

        $user->forceFill(['email_verified_at' => now()])->save();
        Notification::fake();
        $this->actingAs($user->fresh())->post(route('verification.send'))->assertSessionHas('success');
        Notification::assertNothingSent();
    }

    public function test_changing_email_requires_confirmation_of_the_new_address(): void
    {
        Notification::fake();
        $org = $this->organization();
        $user = User::factory()->create(['email' => 'old@example.test', 'email_verified_at' => now(), 'password' => 'long-enough-password']);
        $user->organizations()->attach($org, ['role' => 'volunteer']);

        $this->actingAs($user)->put(route('account.profile.update'), [
            'name' => $user->name,
            'email' => 'changed@example.test',
            'current_password' => 'long-enough-password',
        ])->assertRedirect();

        $fresh = $user->fresh();
        $this->assertNull($fresh->email_verified_at);
        Notification::assertSentTo($fresh, VerifyEmail::class);
    }

    public function test_completing_a_password_reset_confirms_the_inbox(): void
    {
        $org = $this->organization();
        $user = $this->unverifiedVolunteer($org);
        $token = Password::broker()->createToken($user);

        $this->post(route('account.password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])->assertRedirect(route('login'));

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_org_admin_can_resend_confirmation_only_for_unconfirmed_members(): void
    {
        Notification::fake();
        $org = $this->organization('alpha');
        $admin = User::factory()->create();
        $admin->organizations()->attach($org, ['role' => 'admin']);
        $pending = $this->unverifiedVolunteer($org);
        $confirmed = User::factory()->create(['email_verified_at' => now()]);
        $confirmed->organizations()->attach($org, ['role' => 'volunteer']);

        $this->actingAs($admin)->post(route('account.organizations.switch', $org));
        $this->get(route('admin.users.index'))->assertOk()
            ->assertSee(route('admin.users.verification-email', $pending), false)
            ->assertDontSee(route('admin.users.verification-email', $confirmed), false)
            ->assertSee('Email not confirmed');

        $this->post(route('admin.users.verification-email', $pending))->assertSessionHas('success');
        Notification::assertSentTo($pending, VerifyEmail::class);
        $this->assertDatabaseHas('audit_events', ['event_type' => 'account.verification_email_sent', 'subject_user_id' => $pending->id]);
    }

    public function test_admin_cannot_send_confirmation_to_someone_outside_their_organization(): void
    {
        Notification::fake();
        $org = $this->organization('alpha');
        $other = $this->organization('beta');
        $admin = User::factory()->create();
        $admin->organizations()->attach($org, ['role' => 'admin']);
        $outsider = $this->unverifiedVolunteer($other);

        $this->actingAs($admin)->post(route('account.organizations.switch', $org));
        $this->post(route('admin.users.verification-email', $outsider))->assertNotFound();
        Notification::assertNothingSent();
    }

    public function test_homepage_offers_account_creation_to_guests(): void
    {
        $this->organization();
        $this->get('/quiet-corner')->assertOk()->assertSee('Create account')
            ->assertSee('/quiet-corner/account/register', false);
    }
}
