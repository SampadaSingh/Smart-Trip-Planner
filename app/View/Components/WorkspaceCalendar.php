<?php

namespace App\View\Components;

use App\Services\TripLifecycle;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class WorkspaceCalendar extends Component
{
    public array $calendar;

    public function __construct()
    {
        $today = now('Asia/Kathmandu');
        $this->calendar = [
            'today' => $today->format('Y-m-d'),
            'label' => $today->format('D, M j, Y'),
            'trips' => auth()->user()->trips()->whereNull('archived_at')->orderBy('start_date')->orderBy('id')
                ->get(['id', 'title', 'start_date', 'end_date', 'status', 'timezone', 'archived_at'])->map(fn ($trip) => [
                    'title' => $trip->title, 'start' => $trip->start_date->format('Y-m-d'),
                    'end' => $trip->end_date->format('Y-m-d'), 'status' => strtolower(app(TripLifecycle::class)->label($trip->state())),
                    'url' => route('traveler.trips.show', $trip),
                ])->all(),
        ];
    }

    public function render(): View
    {
        return view('components.workspace-calendar');
    }
}
