            <h2 class="mb-3 text-lg font-semibold">{{ $heading }}</h2>
            <ol class="m-0 grid list-none gap-3 p-0">
                @foreach($days as $day => $stages)
                    <li class="rounded border border-slate-200 p-3">
                        <strong>Day {{ $day }}</strong>
                        @foreach($stages as $stage)
                            <p class="mt-1 text-sm">
                                @if($stage->travel_mode === 'rest')
                                    Rest / acclimatisation at {{ $stage->to_name }}
                                @else
                                    {{ $stage->from_name }} → {{ $stage->to_name }}
                                    @php
                                        $bits = [match($stage->travel_mode) { 'jeep' => 'by jeep/bus', 'flight' => 'by flight', default => 'walk' }];
                                        if ($stage->walking_duration_minutes) { $bits[] = '~'.intdiv($stage->walking_duration_minutes, 60).'h'.($stage->walking_duration_minutes % 60 ? sprintf('%02d', $stage->walking_duration_minutes % 60) : ''); }
                                        if ($stage->distance_km) { $bits[] = round($stage->distance_km, 1).' km mapped'; } elseif ($stage->travel_mode === 'walk') { $bits[] = 'path not mapped, straight line shown'; }
                                    @endphp
                                    <span class="field-hint">({{ implode(', ', $bits) }})</span>
                                @endif
                            </p>
                            @if($stage->stage_notes)<p class="field-hint text-xs">{{ $stage->stage_notes }}</p>@endif
                            @php($mapStage = collect($mapConfig['trek']['stages'])->firstWhere('id', $stage->id))
                            @if(!empty($mapStage['via']))<p class="trek-via-stops">Via {{ implode(' → ', $mapStage['via']) }}</p>@endif
                            <button type="button" class="text-link trek-stage-focus" data-trek-stage="{{ $stage->id }}">Show on map · Stop {{ $mapStage['from_stop'] }} → {{ $mapStage['to_stop'] }}</button>
                        @endforeach
                        @php($last = $stages->last())
                        @if($last->overnight_altitude_m)<p class="field-hint text-xs">Overnight {{ $last->to_name }} · {{ number_format($last->overnight_altitude_m) }} m</p>@endif
                    </li>
                @endforeach
            </ol>
