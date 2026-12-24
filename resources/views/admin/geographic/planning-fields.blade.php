<h2 class="mt-6">Reviewed planning evidence</h2><p class="field-hint">Blank fee/duration values remain unknown. Enter zero only for known free admission. Keep source notes and dates accurate.</p>
<div class="profile-form-grid">
<div class="form-field"><label for="place-fee-currency">Fee currency</label><select id="place-fee-currency" name="fee_currency" required><option value="">Choose fee currency</option>@foreach(config('travel.currencies') as $code=>$label)<option value="{{ $code }}" @selected(old('fee_currency',$place->fee_currency)===$code)>{{ $code }} · {{ $label }}</option>@endforeach</select></div>
<div class="form-field"><label for="place-nepali-fee">Nepali entry fee (same currency)</label><input id="place-nepali-fee" name="nepali_entrance_fee" type="number" min="0" step="0.01" value="{{ old('nepali_entrance_fee',$place->nepali_entrance_fee) }}"></div>
<div class="form-field"><label for="place-fee-basis">Entry fee cost basis</label><select id="place-fee-basis" name="fee_basis"><option value="">Unknown basis</option><option value="per_person" @selected(old('fee_basis',$place->fee_basis)==='per_person')>Per person</option><option value="per_group" @selected(old('fee_basis',$place->fee_basis)==='per_group')>Per group / visit</option></select></div>
<div class="form-field"><label for="place-coordinate-source">Coordinate origin</label><select id="place-coordinate-source" name="coordinate_source"><option value="">Unknown origin</option>@foreach(['osm_node'=>'OSM node','osm_point'=>'OSM source point','osm_center'=>'OSM representative center','osm_bbox_midpoint'=>'OSM bounding-box midpoint','administrator'=>'Administrator supplied'] as $key=>$label)<option value="{{ $key }}" @selected(old('coordinate_source',$place->coordinate_source)===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="form-field"><label for="place-coordinates-verified">Coordinates / entrance verification date</label><input type="date" id="place-coordinates-verified" name="coordinates_verified_at" value="{{ old('coordinates_verified_at',$place->coordinates_verified_at?->format('Y-m-d')) }}"></div>
</div>
@foreach(['fee_source_notes'=>'Fee source, applicability and reviewed assumptions','duration_source_notes'=>'Visit duration source / reviewed basis','coordinate_notes'=>'Coordinate / entrance evidence and limitations'] as $field=>$label)<div class="form-field"><label for="place-{{ $field }}">{{ $label }}</label><textarea id="place-{{ $field }}" name="{{ $field }}" rows="2" maxlength="5000">{{ old($field,$place->$field) }}</textarea></div>@endforeach
<h2 class="mt-6">Weighted attraction interests</h2><p class="field-hint">Weights range from 0 to 1 (up to four decimals). Blank removes an association; zero retains it without a scoring contribution. Inactive tags remain visible for existing associations and do not satisfy readiness.</p>
<input type="hidden" name="tags_present" value="1">
@php
    $oldTags=collect(is_array(old('tags')) ? old('tags') : [])->filter(fn($row)=>is_array($row) && is_scalar($row['tag_id'] ?? null))->keyBy('tag_id');
    $savedWeights=$place->tags->keyBy('id');
@endphp
<div class="profile-form-grid">@forelse($interestTags as $tag)
@php
    $weight=old('tags_present') ? ($oldTags[$tag->id]['weight'] ?? '') : ($savedWeights->get($tag->id)?->pivot?->weight ?? '');
    $weight=is_scalar($weight) ? $weight : '';
@endphp
<div class="form-field"><label for="tag-weight-{{ $tag->id }}">{{ $tag->name }}{{ $tag->is_active ? '' : ' (inactive)' }}</label><input type="hidden" name="tags[{{ $tag->id }}][tag_id]" value="{{ $tag->id }}"><input id="tag-weight-{{ $tag->id }}" name="tags[{{ $tag->id }}][weight]" type="number" min="0" max="1" step="0.0001" value="{{ $weight }}"></div>@empty<p>No interest tags yet. <a class="text-link" href="{{ route('admin.geographic.references.index','interests') }}">Manage interest tags</a>.</p>@endforelse</div>
<h2 class="mt-6">Reviewed structured opening hours</h2>
<p class="field-hint">Missing weekdays mean unknown. Supply all seven days explicitly before marking the schedule reviewed. Weekly rules are anchored to the opening weekday; overnight hours can continue into a weekday with no new openings. Special dates override the entire local date, including incoming overnight hours. Add another row for each separate interval.</p>
<div class="form-field"><label for="raw-osm-hours">Raw OSM opening-hours text (source evidence)</label><textarea id="raw-osm-hours" rows="2" readonly>{{ $place->opening_hours ?? 'Unknown / absent in source data' }}</textarea><p class="field-hint">Source synchronization can refresh this text. It never replaces the structured schedule below.</p></div>
<div class="profile-form-grid">
<div class="form-field"><label for="place-hours-status">Structured schedule review</label><select id="place-hours-status" name="hours_status">@foreach(['unknown'=>'Unknown','draft'=>'Draft / incomplete','reviewed'=>'Reviewed'] as $key=>$label)<option value="{{ $key }}" @selected(old('hours_status',$place->hours_status ?? 'unknown')===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="form-field"><label for="place-hours-timezone">IANA timezone</label><input id="place-hours-timezone" name="hours_timezone" maxlength="64" placeholder="Asia/Kathmandu" value="{{ old('hours_timezone',$place->hours_timezone) }}"></div>
<div class="form-field"><label for="place-hours-verified">Schedule verification date</label><input type="date" id="place-hours-verified" name="hours_verified_at" value="{{ old('hours_verified_at',$place->hours_verified_at?->format('Y-m-d')) }}"></div>
</div>
<div class="form-field"><label for="place-hours-source">Schedule source / reviewed assumptions</label><textarea id="place-hours-source" name="hours_source_notes" rows="3" maxlength="5000">{{ old('hours_source_notes',$place->hours_source_notes) }}</textarea></div>
@foreach([false,true] as $exception)
@php
    $field=$exception ? 'date_exceptions' : 'weekly_hours';
    $rows=old($field,$exception ? $exceptionRows : $weeklyRows);
    $rows=is_array($rows) ? array_values(array_filter($rows,'is_array')) : [];
@endphp
<section class="my-6" data-schedule-editor data-next-index="{{ count($rows) }}"><h3 class="font-semibold mb-4">{{ $exception ? 'Closure dates and special-date exceptions' : 'Weekly hours' }}</h3><input type="hidden" name="{{ $field }}_present" value="1"><div class="grid gap-4" data-schedule-rows>@foreach($rows as $index=>$row)@include('admin.geographic.schedule-row', ['exception'=>$exception,'index'=>$index,'row'=>$row])@endforeach</div><template data-schedule-template>@include('admin.geographic.schedule-row',['exception'=>$exception,'index'=>'__INDEX__','row'=>[]])</template><button type="button" class="button button-outline button-small mt-4" data-add-schedule>{{ $exception ? 'Add special date / closure' : 'Add weekly interval' }}</button></section>
@endforeach
