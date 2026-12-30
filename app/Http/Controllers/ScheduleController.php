<?php

namespace App\Http\Controllers;

use App\Exports\ReceiveSpeakersExport;
use App\Exports\ScheduleExport;
use App\Http\Requests\SaveReceiveWeeksRequest;
use App\Http\Requests\SaveSendWeeksRequest;
use App\Http\Requests\ScheduleRequest;
use App\Models\Schedule;
use App\Models\Speaker;
use App\Models\Speech;
use App\Services\ScheduleService;
use App\Services\SpeechAvailabilityService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Session;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class ScheduleController extends Controller
{
    public function __construct(public ScheduleService $scheduleService, public Request $request) {}

    public function index()
    {
        $search = [];

        if ($this->request->has('search')) {
            $search['searchString'] = $this->request->get('search');
        }

        if ($this->request->has('searchDate')) {
            $search['searchDate'] = $this->request->get('searchDate');
        }

        [$field, $dir] = $this->resolveSorting($this->request, [
            'month' => 'month',
            'congregation' => 'congregation',
            'day' => 'day',
        ], 'month', 'desc');

        $list = $this->scheduleService
            ->list($search)
            ->orderBy($field, $dir)
            ->paginate($this->request->get('perPage', 12))
            ->withQueryString()
            ->onEachSide(1);

        return Inertia::render('Schedule/List', [
            'name' => 'Arranjos',
            'list' => $list,
            'filters' => $this->request->only(['search', 'searchDate', 'orderField', 'orderDir', 'page']),
        ]);
    }

    public function store(ScheduleRequest $scheduleRequest)
    {
        $schedule = new Schedule;
        $schedule->month = '01/'.$scheduleRequest->formatted_month;
        $schedule->congregation = $scheduleRequest->congregation;
        $schedule->day = $scheduleRequest->day;
        $schedule->hour = $scheduleRequest->hour;
        $schedule->address = $scheduleRequest->address;
        $schedule->contact = $scheduleRequest->contact;
        $schedule->phone = $scheduleRequest->phone;

        $schedule->user_created_id = $scheduleRequest->user()->id;

        if (! $this->scheduleService->create($schedule)['success']) {
            return $this->failedToSave();
        }

        Session::flash('message', ['value' => 'Criado com sucesso!', 'uuid' => uniqid()]);

        return Redirect::route('schedules.show', $schedule->id);
    }

    public function create()
    {
        return Inertia::render('Schedule/Create', [
            'name' => 'Novo arranjo',
        ]);
    }

    public function show($schedule, SpeechAvailabilityService $speechAvailability)
    {
        $name = 'Alterar arranjo';
        $schedule = Schedule::whereId($schedule)
            ->with(['userCreated', 'userUpdated', 'toReceive', 'toSend'])
            ->first();
        $speeches = Speech::usable()->orderBy('number')->get();
        $speakers = Speaker::orderBy('name')->get();
        $speechDates = $schedule ? $speechAvailability->datesAround($schedule) : [];

        return Inertia::render('Schedule/Show', compact('name', 'schedule', 'speeches', 'speakers', 'speechDates'));
    }

    public function update(ScheduleRequest $scheduleRequest, Schedule $schedule)
    {
        $schedule->month = '01/'.$scheduleRequest->formatted_month;
        $schedule->congregation = $scheduleRequest->congregation;
        $schedule->day = $scheduleRequest->day;
        $schedule->hour = $scheduleRequest->hour;
        $schedule->address = $scheduleRequest->address;
        $schedule->contact = $scheduleRequest->contact;
        $schedule->phone = $scheduleRequest->phone;

        $schedule->user_updated_id = $scheduleRequest->user()->id;

        if (! $this->scheduleService->update($schedule)['success']) {
            return $this->failedToSave();
        }

        Session::flash('message', ['value' => 'Atualizado com sucesso!', 'uuid' => uniqid()]);

        return Redirect::route('schedules.show', $schedule->id);
    }

    /**
     * Send the user back to the form with a general error, keeping what was typed.
     */
    private function failedToSave(): RedirectResponse
    {
        return Redirect::back()
            ->withInput()
            ->withErrors(['schedule' => 'Não foi possível salvar o arranjo. Tente novamente.']);
    }

    public function destroy(Schedule $schedule)
    {
        $this->scheduleService->delete($schedule);

        Session::flash('message', ['value' => 'Excluído com sucesso!', 'uuid' => uniqid()]);

        return Redirect::back();
    }

    public function saveReceive(SaveReceiveWeeksRequest $saveReceiveWeeksRequest, Schedule $schedule)
    {
        $this->scheduleService->syncReceiveWeeks($schedule, $saveReceiveWeeksRequest->validated('weeks'));

        Session::flash('message', ['value' => 'Atualizado com sucesso!', 'uuid' => uniqid()]);

        return Redirect::route('schedules.show', $schedule->id);
    }

    public function saveSend(SaveSendWeeksRequest $saveSendWeeksRequest, Schedule $schedule)
    {
        $this->scheduleService->syncSendWeeks($schedule, $saveSendWeeksRequest->validated('weeks'));

        Session::flash('message', ['value' => 'Atualizado com sucesso!', 'uuid' => uniqid()]);

        return Redirect::route('schedules.show', $schedule->id);
    }

    public function downloadPdf(Schedule $schedule)
    {
        $schedule->load(['toReceive.speech']);

        $pdf = Pdf::loadView('pdfs.quadro', $schedule->toArray());

        return $pdf->download('quadro.pdf');
    }

    public function downloadCsv(Schedule $schedule)
    {
        return Excel::download(new ScheduleExport($schedule), 'schedule.csv', \Maatwebsite\Excel\Excel::CSV);
    }

    public function downloadReceiveSpeakersCsv(Schedule $schedule)
    {
        $schedule->load(['toReceive.speech']);

        return Excel::download(new ReceiveSpeakersExport($schedule), 'receive_speakers.csv', \Maatwebsite\Excel\Excel::CSV);
    }
}
