@php
    $prefix=$exception ? 'date_exceptions' : 'weekly_hours';
    $value=fn($key,$default='')=>is_scalar($row[$key] ?? null) ? $row[$key] : $default;
    $uid=$prefix.'-'.$index;
@endphp
<fieldset class="border border-line rounded-lg p-4 grid gap-4" data-schedule-row>
    <legend class="px-2 font-semibold">{{ $exception ? 'Special date / closure' : 'Weekly interval' }}</legend>
    <div class="profile-form-grid">
    @if($exception)<div class="form-field"><label for="{{ $uid }}-date">Exception date</label><input type="date" id="{{ $uid }}-date" name="{{ $prefix }}[{{ $index }}][exception_date]" value="{{ $value('exception_date') }}" required></div>
    @else<div class="form-field"><label for="{{ $uid }}-day">Opening weekday</label><select id="{{ $uid }}-day" name="{{ $prefix }}[{{ $index }}][day_of_week]">@foreach(['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $day=>$label)<option value="{{ $day }}" @selected((string)$value('day_of_week',0)===(string)$day)>{{ $label }}</option>@endforeach</select></div>@endif
    @foreach(['opens_at'=>'Opens at','closes_at'=>'Closes at'] as $field=>$label)<div class="form-field"><label for="{{ $uid }}-{{ $field }}">{{ $label }}</label><input data-interval-time type="time" step="60" id="{{ $uid }}-{{ $field }}" name="{{ $prefix }}[{{ $index }}][{{ $field }}]" value="{{ $value($field) }}"></div>@endforeach
    </div>
    <div class="flex flex-wrap gap-4">@foreach(['is_closed'=>'Closed','is_all_day'=>'Open all day','closes_next_day'=>'Closes the next day (overnight)'] as $field=>$label)<label class="checkbox-field"><input type="checkbox" data-interval-flag="{{ $field }}" name="{{ $prefix }}[{{ $index }}][{{ $field }}]" value="1" @checked($value($field,false))>{{ $label }}</label>@endforeach</div>
    @if($exception)
    <div class="form-field"><label for="{{ $uid }}-reason">Reason / source description</label><input id="{{ $uid }}-reason" name="{{ $prefix }}[{{ $index }}][reason]" maxlength="255" value="{{ $value('reason') }}" required></div>
    <div class="profile-form-grid"><div class="form-field"><label for="{{ $uid }}-url">Source URL (optional)</label><input id="{{ $uid }}-url" name="{{ $prefix }}[{{ $index }}][source_url]" type="url" maxlength="500" value="{{ $value('source_url') }}"></div><div class="form-field"><label for="{{ $uid }}-verified">Exception verification date</label><input type="date" id="{{ $uid }}-verified" name="{{ $prefix }}[{{ $index }}][verified_at]" value="{{ $value('verified_at') }}"></div></div>
    @else<div class="form-field"><label for="{{ $uid }}-notes">Interval notes (optional)</label><input id="{{ $uid }}-notes" name="{{ $prefix }}[{{ $index }}][notes]" maxlength="255" value="{{ $value('notes') }}"></div>@endif
    <button type="button" class="text-link justify-self-start" data-remove-schedule>Remove this rule</button>
</fieldset>
