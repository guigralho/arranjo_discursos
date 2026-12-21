<?php

namespace App\Http\Controllers;

use App\Exports\ScheduleOfferExport;
use App\Http\Requests\ScheduleOfferRequest;
use App\Models\Schedule;
use App\Models\Speaker;
use App\Services\ScheduleOfferService;
use App\Services\SpeakerRotationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The monthly offer to the partner congregation: which of our speakers to send them and the files that go with it.
 */
class ScheduleOfferController extends Controller
{
    public function __construct(
        private readonly SpeakerRotationService $rotation,
        private readonly ScheduleOfferService $offers,
    ) {}

    /**
     * Speakers available for this arrangement, in rotation order.
     */
    public function show(Schedule $schedule): JsonResponse
    {
        return response()->json([
            'slots' => $schedule->toSend()->count(),
            'candidates' => $this->rotation->queueFor($schedule)->map(fn (Speaker $speaker): array => [
                'id' => $speaker->id,
                'name' => $speaker->name,
                'privilege' => $speaker->privilege,
                'last_speech_at' => $speaker->last_speech_at,
                'speeches_count' => $speaker->speeches_count,
            ])->values(),
        ]);
    }

    /**
     * Record that the offer went out with these speakers.
     */
    public function store(ScheduleOfferRequest $request, Schedule $schedule): JsonResponse
    {
        $this->offers->recordOffer($schedule, $request->speakerIds());

        return response()->json([
            'offered_speaker_ids' => $schedule->offered_speaker_ids,
            'offer_sent_at' => $schedule->offer_sent_at?->toJSON(),
        ]);
    }

    public function downloadExcel(ScheduleOfferRequest $request, Schedule $schedule): BinaryFileResponse
    {
        $offer = $this->offers->offerFor($schedule, $request->speakerIds());

        return Excel::download(new ScheduleOfferExport($offer), $this->fileName($schedule, 'xlsx'));
    }

    public function downloadPdf(ScheduleOfferRequest $request, Schedule $schedule): Response
    {
        $offer = $this->offers->offerFor($schedule, $request->speakerIds());

        return Pdf::loadView('pdfs.pedido', $offer)->download($this->fileName($schedule, 'pdf'));
    }

    private function fileName(Schedule $schedule, string $extension): string
    {
        return 'pedido-'.Str::slug($schedule->congregation).'-'.str_replace('/', '-', $schedule->month_year).'.'.$extension;
    }
}
