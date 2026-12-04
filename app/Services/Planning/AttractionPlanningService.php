<?php

namespace App\Services\Planning;

use App\Models\AdminActivityLog;
use App\Models\Attraction;
use App\Models\User;
use App\Services\Geographic\DataQualityScoreService;
use App\Services\Geographic\SourcePrecedenceService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AttractionPlanningService
{
    public function update(Attraction $attraction, array $input, User $admin): void
    {
        DB::transaction(function () use ($attraction, $input, $admin) {
            $place = Attraction::whereKey($attraction->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($admin)->authorize('update', $place);

            $data = Arr::except($input, ['tags', 'tags_present', 'weekly_hours', 'weekly_hours_present', 'date_exceptions', 'date_exceptions_present', 'confirm_outside_nepal']);
            $before = $place->only(array_keys($data));

            $coordinatesChanged = false;
            foreach (['latitude', 'longitude'] as $field) {
                if (array_key_exists($field, $data) && (($data[$field] === null) !== ($place->$field === null) || ($data[$field] !== null && (float) $data[$field] !== (float) $place->$field))) {
                    $coordinatesChanged = true;
                }
            }
            if ($coordinatesChanged) {
                $data['coordinate_source'] = 'administrator';
                $data['coordinates_verified_at'] = $data['coordinates_verified_at'] ?? null;
            }
            if (array_key_exists('weekly_hours', $input) || array_key_exists('date_exceptions', $input)) {
                $hours = app(OpeningHoursService::class);
                [$weekly, $exceptions] = $hours->rows($place);
                $errors = $hours->validationErrors($input['weekly_hours'] ?? $weekly, $input['date_exceptions'] ?? $exceptions);
                if ($errors) {
                    throw ValidationException::withMessages($errors);
                }
            }
            if (($data['verification_status'] ?? null) === 'verified' || in_array($data['readiness_status'] ?? null, ['verified', 'published'], true)) {
                $data['last_verified_at'] = today();
            }
            if (array_intersect(['hours_status', 'hours_timezone', 'hours_source_notes', 'hours_verified_at'], array_keys($input)) && ! isset($hours)) {
                $hours = app(OpeningHoursService::class);
                [$weekly, $exceptions] = $hours->rows($place);
            }
            $data['last_human_reviewed_at'] = now();
            $data['reviewed_by_user_id'] = $admin->id;

            $place->fill($data);
            if (isset($hours)) {
                $errors = $hours->reviewErrors($place, $input['weekly_hours'] ?? $weekly, $input['date_exceptions'] ?? $exceptions);
                if ($errors) {
                    throw ValidationException::withMessages($errors);
                }
            }

            $protected = array_keys(Arr::except($data, ['last_human_reviewed_at', 'reviewed_by_user_id', 'last_verified_at']));
            if (array_key_exists('tags', $input)) {
                $place->tags()->sync(collect($input['tags'])->mapWithKeys(fn ($row) => [$row['tag_id'] => ['weight' => $row['weight']]])->all());
                $protected[] = 'tags';
            }
            foreach (['weekly_hours' => ['weeklyHours', 'day_of_week'], 'date_exceptions' => ['dateExceptions', 'exception_date']] as $field => [$relation, $scope]) {
                if (! array_key_exists($field, $input)) {
                    continue;
                }
                $place->$relation()->delete();
                $orders = [];
                foreach ($input[$field] as $row) {
                    $key = $row[$scope];
                    $row['interval_order'] = $orders[$key] ?? 0;
                    $orders[$key] = $row['interval_order'] + 1;
                    $place->$relation()->create($row);
                }
                $protected[] = $field;
            }
            $place->curated_fields = array_values(array_unique(array_merge($place->curated_fields ?? [], $protected)));
            $place->save();

            $provenanceFields = array_values(array_diff($protected, ['readiness_status', 'verification_status', 'is_active']));
            if ($provenanceFields !== []) {
                app(SourcePrecedenceService::class)->recordCuratedProvenance($place, $provenanceFields, $admin);
            }

            app(DataQualityScoreService::class)->refreshAttraction($place->fresh(['destination', 'category', 'tags', 'media', 'aliases', 'provenances', 'weeklyHours', 'dateExceptions']));

            $after = $place->fresh()->only(array_keys($before));
            AdminActivityLog::create([
                'admin_user_id' => $admin->id,
                'action' => 'geographic.attraction.updated',
                'entity_type' => Attraction::class,
                'entity_id' => $place->id,
                'description' => 'Protected fields updated: '.implode(', ', $protected),
                'old_values' => $before,
                'new_values' => $after,
                'created_at' => now(),
            ]);
        }, 3);
    }
}
