<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Schedule;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(private readonly ScheduleService $scheduleService) {}

    /**
     * How long an invitation link to join the user's congregation stays valid.
     */
    private const INVITATION_LIFETIME_IN_DAYS = 3;

    /**
     * Display the user's profile form, with a fresh link to invite people into the user's congregation.
     */
    public function edit(Request $request): Response
    {
        $invitationExpiresAt = now()->addDays(self::INVITATION_LIFETIME_IN_DAYS);

        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => session('status'),
            'invitation' => [
                'url' => URL::temporarySignedRoute('register.invitation', $invitationExpiresAt, ['inviter' => $request->user()]),
                'expiresAt' => $invitationExpiresAt->format('d/m/Y H:i'),
            ],
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $meetingDayChanged = $request->user()->isDirty('meeting_day');
        $oldMeetingDay = $request->user()->getOriginal('meeting_day');

        $request->user()->save();

        if ($meetingDayChanged && $oldMeetingDay !== null && $request->user()->meeting_day !== null) {
            $this->moveReceiveDates((int) $oldMeetingDay, (int) $request->user()->meeting_day);
        }

        return Redirect::route('profile.edit');
    }

    /**
     * Move the receive dates still ahead (this month onwards) from the old meeting day to the new one.
     * Past dates stay as they were, and a filled row that would leave the month keeps its date instead of being deleted.
     */
    private function moveReceiveDates(int $oldDay, int $newDay): void
    {
        Schedule::where('month', '>=', now()->startOfMonth()->format('Y-m-d'))
            ->get()
            ->each(fn (Schedule $schedule) => $this->scheduleService->realignDates(
                $schedule,
                'toReceive',
                $newDay,
                fn (Carbon $date): bool => $date->dayOfWeek === $oldDay,
            ));
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current-password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
