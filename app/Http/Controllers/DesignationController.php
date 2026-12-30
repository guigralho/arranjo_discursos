<?php

namespace App\Http\Controllers;

use App\Models\SendSpeakers;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page a speaker opens from the WhatsApp message to say whether they can give the talk, without logging in.
 * The random token is the only key, so the queries skip the tenant scope and show nothing beyond the designation.
 * Opening the page never changes anything (link previews open it too); only the answer buttons do.
 */
class DesignationController extends Controller
{
    public function show(string $token): Response
    {
        $row = $this->designation($token);

        return Inertia::render('Designation/Show', [
            'token' => $token,
            'designation' => [
                'speaker' => $row->speaker->name,
                'date' => $row->date,
                'weekday' => Carbon::parse($row->getRawOriginal('date'))->locale('pt_BR')->translatedFormat('l'),
                'congregation' => $row->schedule->congregation,
                'hour' => $row->schedule->hour,
                'address' => $row->schedule->address,
                'speech' => $row->speech ? ['number' => $row->speech->number, 'theme' => $row->speech->theme] : null,
                'status' => $row->status,
                'can_answer' => $this->canAnswer($row),
            ],
        ]);
    }

    public function update(Request $request, string $token): RedirectResponse
    {
        $row = $this->designation($token);
        abort_unless($this->canAnswer($row), 410);

        $answer = $request->validate([
            'answer' => ['required', Rule::in([SendSpeakers::STATUS_CONFIRMED, SendSpeakers::STATUS_DECLINED])],
        ])['answer'];

        $row->recordAnswer($answer);

        return Redirect::route('designations.show', $token);
    }

    private function designation(string $token): SendSpeakers
    {
        return SendSpeakers::withoutGlobalScopes()
            ->where('response_token', $token)
            ->whereNotNull('speaker_id')
            ->whereHas('schedule', fn ($query) => $query->withoutGlobalScopes()->whereNull('deleted_at'))
            ->with([
                'schedule' => fn ($query) => $query->withoutGlobalScopes(),
                'speaker' => fn ($query) => $query->withoutGlobalScopes(),
                'speech',
            ])
            ->firstOrFail();
    }

    /**
     * Answers are taken until the day of the talk.
     */
    private function canAnswer(SendSpeakers $row): bool
    {
        return Carbon::parse($row->getRawOriginal('date'))->greaterThanOrEqualTo(today());
    }
}
