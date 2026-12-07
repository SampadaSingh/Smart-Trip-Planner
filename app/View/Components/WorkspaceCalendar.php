<?php

namespace App\View\Components;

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
            'trips' => auth()->user()->trips()->orderBy('start_date')->orderBy('id')
                ->get(['id', 'title', 'start_date', 'end_date', 'status'])->map(fn ($trip) => [
                    'title' => $trip->title, 'start' => $trip->start_date->format('Y-m-d'),
                    'end' => $trip->end_date->format('Y-m-d'), 'status' => $trip->status,
                    'url' => route('traveler.trips.show', $trip),
                ])->all(),
        ];
    }

    public function render(): View
    {
        return view('components.workspace-calendar');
    }
}
