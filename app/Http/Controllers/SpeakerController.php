<?php

namespace App\Http\Controllers;

use App\Exports\SpeakerSpeechesExport;
use App\Http\Requests\SpeakerRequest;
use App\Models\Speaker;
use App\Models\Speech;
use App\Services\SpeakerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Session;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class SpeakerController extends Controller
{
    public function __construct(public SpeakerService $speakerService, public Request $request) {}

    public function index()
    {
        $search = [];

        if ($this->request->has('search')) {
            $search['searchString'] = $this->request->get('search');
        }

        [$field, $dir] = $this->resolveSorting($this->request, [
            'speakers.id' => 'speakers.id',
            'name' => 'speakers.name',
            'privilege' => 'speakers.privilege',
            'last_speech_at' => 'last_speech_at',
            'max(send_speakers.date)' => 'last_speech_at',
        ], 'speakers.id');

        $list = $this->speakerService
            ->list($search)
            ->select('speakers.id', 'speakers.name', 'speakers.privilege', 'speakers.phone', 'speakers.paused_until')
            ->withSpeechHistory()
            ->orderBy(DB::raw($field), $dir)
            ->paginate($this->request->get('perPage', 10))
            ->withQueryString()
            ->onEachSide(1);

        return Inertia::render('Speaker/List', [
            'name' => 'Oradores',
            'list' => $list,
            'filters' => $this->request->only(['search', 'orderField', 'orderDir', 'page']),
        ]);
    }

    public function store(SpeakerRequest $speakerRequest)
    {

        $speaker = new Speaker;
        $speaker->privilege = $speakerRequest->privilege;
        $speaker->name = $speakerRequest->name;
        $speaker->phone = $speakerRequest->phone;
        $this->fillPause($speaker, $speakerRequest);

        $speaker->user_created_id = $speakerRequest->user()->id;

        $this->speakerService->create($speaker);

        Session::flash('message', ['value' => 'Criado com sucesso!', 'uuid' => uniqid()]);

        return Redirect::route('speakers.show', $speaker->id);
    }

    public function create()
    {
        return Inertia::render('Speaker/Create', [
            'name' => 'Novo orador',
        ]);
    }

    public function show($speaker)
    {
        $name = 'Alterar orador';
        $speaker = Speaker::whereId($speaker)
            ->with(['userCreated:id,name', 'userUpdated:id,name'])
            ->select(['id', 'name', 'privilege', 'phone', 'paused_until', 'pause_reason', 'user_created_id', 'user_updated_id', 'created_at', 'updated_at'])
            ->first();

        $speeches = Speech::query()
            ->whereNotExists(function ($query) use ($speaker) {
                $query->selectRaw('1')
                    ->from('speaker_speech')
                    ->whereColumn('speeches.id', 'speaker_speech.speech_id')
                    ->where('speaker_speech.speaker_id', $speaker->id);
            })
            ->select(['id', 'number', 'theme'])
            ->orderBy('number')
            ->get();

        $mySpeeches = $speaker->speeches()
            ->select(['speeches.id', 'speeches.number', 'speeches.theme'])
            ->orderBy('number')
            ->paginate(10);

        return Inertia::render('Speaker/Show', compact('name', 'speaker', 'mySpeeches', 'speeches'));
    }

    public function update(SpeakerRequest $speakerRequest, Speaker $speaker)
    {
        $speaker->privilege = $speakerRequest->privilege;
        $speaker->name = $speakerRequest->name;
        $speaker->phone = $speakerRequest->phone;
        $this->fillPause($speaker, $speakerRequest);

        $speaker->user_updated_id = $speakerRequest->user()->id;

        $this->speakerService->create($speaker);

        Session::flash('message', ['value' => 'Atualizado com sucesso!', 'uuid' => uniqid()]);

        return Redirect::route('speakers.show', $speaker->id);
    }

    /**
     * Take the speaker out of the rotation until the given day (inclusive); the reason only matters while paused.
     */
    private function fillPause(Speaker $speaker, SpeakerRequest $speakerRequest): void
    {
        $speaker->paused_until = $speakerRequest->filled('paused_until') ? dateConverter($speakerRequest->paused_until) : null;
        $speaker->pause_reason = $speaker->paused_until ? $speakerRequest->pause_reason : null;
    }

    public function destroy(Speaker $speaker)
    {
        $this->speakerService->delete($speaker);

        Session::flash('message', ['value' => 'Excluído com sucesso!', 'uuid' => uniqid()]);

        return Redirect::back();
    }

    public function getSpeeches(Speaker $speaker)
    {
        return $speaker->speeches()->usable()->orderBy('number')->get();
    }

    /**
     * Export the themes prepared by the selected speakers, in the order they were selected.
     * Speakers without themes stay in the file so the partner sees the full list.
     */
    public function downloadSpeeches()
    {
        $ids = $this->request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ])['ids'];

        $speakers = Speaker::query()
            ->with(['speeches' => fn ($query) => $query->usable()])
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (Speaker $speaker) => array_search($speaker->id, $ids))
            ->values();

        $export = new SpeakerSpeechesExport($speakers);

        return Excel::download($export, 'relação_discursos.xlsx');
    }
}
