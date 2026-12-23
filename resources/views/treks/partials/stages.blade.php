{{-- One expandable entry per day of a mapped route. --}}
<ol class="day-list">
    @foreach($days as $day => $stages)
        @php
            $last = $stages->last();
            $walk = $stages->sum('walking_duration_minutes');
            $title = $last->travel_mode === 'rest' ? 'Rest / acclimatisation at '.$last->to_name : $stages->first()->from_name.' → '.$last->to_name;
        @endphp
        <li>
            <details @if($loop->count === 1) open @endif>
                <summary>
                    <span class="day-text">
                        <span class="day-number">Day {{ $day }}</span>
                        <span class="day-title">{{ $title }}</span>
                        <span class="day-meta">
                            @if($walk)<span><x-planner-icon name="clock" />~{{ intdiv($walk, 60) }}h{{ $walk % 60 ? sprintf('%02d', $walk % 60) : '' }}</span>@endif
                            @if($last->overnight_altitude_m)<span><x-planner-icon name="altitude" />{{ number_format($last->overnight_altitude_m) }} m</span>@endif
                        </span>
                    </span>
                </summary>
                <div class="day-body">
                    @foreach($stages as $stage)
                        @if($stage->travel_mode !== 'rest')
                            @php
                                $bits = [match($stage->travel_mode) { 'jeep' => 'by jeep/bus', 'flight' => 'by flight', default => 'walk' }];
                                if ($stage->distance_km) { $bits[] = round($stage->distance_km, 1).' km mapped'; } elseif ($stage->travel_mode === 'walk') { $bits[] = 'path not mapped, straight line shown'; }
                            @endphp
                            <p class="day-line"><x-planner-icon :name="$stage->travel_mode === 'walk' ? 'route' : 'bus'" /><span>{{ $stage->from_name }} → {{ $stage->to_name }} <span class="field-hint">({{ implode(', ', $bits) }})</span></span></p>
                        @endif
                        @if($stage->stage_notes)<p>{{ $stage->stage_notes }}</p>@endif
                        @if($stage->accommodation)<p class="day-line"><x-planner-icon name="bed" /><span>Stay: {{ $stage->accommodation }}</span></p>@endif
                        @if($stage->meals)<p class="day-line"><x-planner-icon name="utensils" /><span>Meals: {{ $stage->meals }}</span></p>@endif
                        @php($mapStage = collect($mapConfig['trek']['stages'])->firstWhere('id', $stage->id))
                        @if(!empty($mapStage['via']))<p class="trek-via-stops">Via {{ implode(' → ', $mapStage['via']) }}</p>@endif
                        <button type="button" class="text-link trek-stage-focus" data-trek-stage="{{ $stage->id }}">Show on map · Stop {{ $mapStage['from_stop'] }} → {{ $mapStage['to_stop'] }}</button>
                    @endforeach
                </div>
            </details>
        </li>
    @endforeach
</ol>
