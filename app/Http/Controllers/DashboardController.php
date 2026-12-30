<?php

namespace App\Http\Controllers;

use App\Models\Schedule;
use App\Services\MonthCycleService;
use Carbon\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(MonthCycleService $cycle): Response
    {
        $current = Schedule::query()
            ->with(['toReceive.speech', 'toSend.speech', 'toSend.speaker'])
            ->whereDate('month', date('Y-m-01'))
            ->first();

        $nextDate = Carbon::now()->firstOfMonth()->addMonth()->format('Y-m-01');

        $next = Schedule::query()
            ->whereDate('month', $nextDate)
            ->first();

        return Inertia::render('Dashboard', [
            'current' => $current,
            'next' => $next,
            'cycle' => $cycle->summary($next),
        ]);
    }
}
