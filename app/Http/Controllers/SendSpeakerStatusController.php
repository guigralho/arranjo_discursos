<?php

namespace App\Http\Controllers;

use App\Models\SendSpeakers;
use App\Models\Speaker;
use App\Services\SpeakerRotationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;

/**
 * Tracks the invitation of each speaker we send: marked invited when the WhatsApp message goes out,
 * and confirmed or declined when the coordinator hears back. The row comes through the tenant-scoped binding.
 */
class SendSpeakerStatusController extends Controller
{
    public function invite(SendSpeakers $sendSpeakers): RedirectResponse
    {
        abort_unless($sendSpeakers->speaker_id, 422, 'Escolha o orador antes de convidar.');

        $sendSpeakers->markInvited();

        return Redirect::back();
    }

    /**
     * Up to five replacements for a speaker who declined: the rotation queue without anyone already
     * placed in this arrangement, preferring those who prepared the same theme.
     */
    public function substitutes(SendSpeakers $sendSpeakers, SpeakerRotationService $rotation): JsonResponse
    {
        $schedule = $sendSpeakers->schedule;
        $placedIds = $schedule->toSend()
            ->where('status', '!=', SendSpeakers::STATUS_DECLINED)
            ->whereNotNull('speaker_id')
            ->pluck('speaker_id')
            ->push($sendSpeakers->speaker_id);
        $preparedIds = $sendSpeakers->speech_id
            ? DB::table('speaker_speech')->where('speech_id', $sendSpeakers->speech_id)->pluck('speaker_id')
            : collect();

        $candidates = $rotation->queueFor($schedule)
            ->reject(fn (Speaker $speaker) => $placedIds->contains($speaker->id))
            ->sortBy(fn (Speaker $speaker) => $preparedIds->contains($speaker->id) ? 0 : 1)
            ->take(5)
            ->map(fn (Speaker $speaker): array => [
                'id' => $speaker->id,
                'name' => $speaker->name,
                'last_speech_at' => $speaker->last_speech_at,
                'has_speech' => $preparedIds->contains($speaker->id),
            ])
            ->values();

        return response()->json(['candidates' => $candidates]);
    }

    public function update(Request $request, SendSpeakers $sendSpeakers): RedirectResponse
    {
        $status = $request->validate([
            'status' => ['required', Rule::in([
                SendSpeakers::STATUS_PENDING,
                SendSpeakers::STATUS_INVITED,
                SendSpeakers::STATUS_CONFIRMED,
                SendSpeakers::STATUS_DECLINED,
            ])],
        ])['status'];

        abort_unless($sendSpeakers->speaker_id, 422, 'Escolha o orador antes de registrar a resposta.');

        $sendSpeakers->recordAnswer($status);

        return Redirect::back();
    }
}
