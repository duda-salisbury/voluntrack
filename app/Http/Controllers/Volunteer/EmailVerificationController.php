<?php

namespace App\Http\Controllers\Volunteer;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\View\View;

/**
 * Confirms a volunteer's email address. Confirmation is never required to
 * sign in or log hours; the account area shows a reminder until it is done.
 */
class EmailVerificationController extends Controller
{
    public function verify(int $id, string $hash): View
    {
        $user = User::find($id);
        abort_unless($user && hash_equals($hash, sha1($user->getEmailForVerification())), 403);

        $alreadyConfirmed = $user->hasVerifiedEmail();
        if (! $alreadyConfirmed) {
            $user->markEmailAsVerified();
            Event::dispatch(new Verified($user));
            Audit::record('account.email_verified', 'account', 'Confirmed email address',
                actorId: $user->id, subjectUserId: $user->id);
        }

        return view('account.email-verified', [
            'alreadyConfirmed' => $alreadyConfirmed,
            'signedIn' => auth()->check(),
        ]);
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return back()->with('success', 'Your email address is already confirmed.');
        }

        $user->sendEmailVerificationNotification();

        return back()->with('success', "We sent a new confirmation link to {$user->email}. It expires in 60 minutes.");
    }
}
