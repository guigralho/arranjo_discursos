<?php

use App\Http\Controllers\BusController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DesignationController;
use App\Http\Controllers\PassengerController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\ScheduleOfferController;
use App\Http\Controllers\SendSpeakerStatusController;
use App\Http\Controllers\SpeakerController;
use App\Http\Controllers\SpeakerSpeechController;
use App\Http\Controllers\SpeechController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded via bootstrap/app.php within a group which
| contains the "web" middleware group. Now create something great!
|
*/

/*Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});*/

Route::get('/', [DashboardController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');

/* Public: the speaker answers the designation from the link in the WhatsApp message. */
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/designacao/{token}', [DesignationController::class, 'show'])->whereUuid('token')->name('designations.show');
    Route::post('/designacao/{token}', [DesignationController::class, 'update'])->whereUuid('token')->name('designations.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/speakers/download-speeches', [SpeakerController::class, 'downloadSpeeches'])->name('speakers.download-speeches');

    Route::put('/speeches/{speech}/do-not-use', [SpeechController::class, 'toggleDoNotUse'])->name('speeches.do-not-use');
    Route::resource('/speeches', SpeechController::class);
    Route::resource('/speakers', SpeakerController::class);
    Route::get('/speakers/get-speeches/{speaker}', [SpeakerController::class, 'getSpeeches'])->name('speakers.get-speeches');

    Route::resource('/schedules', ScheduleController::class);
    Route::post('/schedules/save-receive/{schedule}', [ScheduleController::class, 'saveReceive'])->name('schedules.save-receive');
    Route::post('/schedules/save-send/{schedule}', [ScheduleController::class, 'saveSend'])->name('schedules.save-send');
    Route::get('/schedules/{schedule}/offer', [ScheduleOfferController::class, 'show'])->name('schedules.offer.show');
    Route::post('/schedules/{schedule}/offer', [ScheduleOfferController::class, 'store'])->name('schedules.offer.store');
    Route::post('/send-speakers/{sendSpeakers}/invite', [SendSpeakerStatusController::class, 'invite'])->name('send-speakers.invite');
    Route::get('/send-speakers/{sendSpeakers}/substitutes', [SendSpeakerStatusController::class, 'substitutes'])->name('send-speakers.substitutes');
    Route::post('/send-speakers/{sendSpeakers}/status', [SendSpeakerStatusController::class, 'update'])->name('send-speakers.status');
    Route::get('/schedules/{schedule}/offer/pdf', [ScheduleOfferController::class, 'downloadPdf'])->name('schedules.offer.pdf');
    Route::get('/download-pdf/{schedule}', [ScheduleController::class, 'downloadPdf'])->name('download-pdf');
    Route::get('/download-csv/{schedule}', [ScheduleController::class, 'downloadCsv'])->name('download-csv');
    Route::get('/download-receive-speakers-csv/{schedule}', [ScheduleController::class, 'downloadReceiveSpeakersCsv'])->name('download-receive-speakers-csv');

    Route::post('/speaker-speech/{speaker}', [SpeakerSpeechController::class, 'store'])->name('speaker-speech.store');
    Route::delete('/speaker-speech/{speaker}/{speech}', [SpeakerSpeechController::class, 'destroy'])->name('speaker-speech.destroy');

    Route::get('/bus/download-list', [BusController::class, 'downloadList'])->name('bus.download-list');
    Route::delete('/bus/delete-all', [BusController::class, 'deleteAll'])->name('bus.delete-all');
    Route::put('/bus/fare', [BusController::class, 'updateFare'])->name('bus.update-fare');
    Route::resource('/bus', BusController::class);

    Route::resource('/passengers', PassengerController::class);
});

require __DIR__.'/auth.php';
