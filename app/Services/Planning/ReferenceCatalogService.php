<?php

namespace App\Services\Planning;

use App\Models\AttractionCategory;
use App\Models\InterestTag;
use App\Models\TransportMode;
use App\Models\TransportRate;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ReferenceCatalogService
{
    public static function model(string $kind): string
    {
        return match ($kind) {
            'categories' => AttractionCategory::class, 'interests' => InterestTag::class,
            'transport-modes' => TransportMode::class, 'transport-rates' => TransportRate::class,
            default => abort(404),
        };
    }

    public function save(string $kind, ?Model $record, array $data, User $admin): Model
    {
        return DB::transaction(function () use ($kind, $record, $data, $admin) {
            $class = self::model($kind);
            Gate::forUser($admin)->authorize($record ? 'update' : 'create', $record ?? $class);
            if ($kind === 'transport-rates') {
                $mode = TransportMode::whereKey($data['transport_mode_id'])->lockForUpdate()->firstOrFail();
                $saved = $record ? $class::whereKey($record->id)->lockForUpdate()->firstOrFail() : new $class;
                $destinationId = array_key_exists('destination_id', $data) ? $data['destination_id'] : $saved->destination_id;
                $effectiveTo = array_key_exists('effective_to', $data) ? $data['effective_to'] : $saved->effective_to?->format('Y-m-d');
                if ($effectiveTo !== null && $effectiveTo < $data['effective_from']) {
                    throw ValidationException::withMessages(['effective_to' => 'The effective end must be on or after the effective start.']);
                }
                if ($data['is_active'] && ! $mode->isSupported()) {
                    throw ValidationException::withMessages(['transport_mode_id' => 'Select an active transport mode supported by the configured provider.']);
                }
                if ($data['is_active']) {
                    $overlap = TransportRate::where('transport_mode_id', $mode->id)->where('destination_id', $destinationId)->where('is_active', true)
                        ->when($record, fn ($query) => $query->whereKeyNot($record->id))
                        ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>=', $data['effective_from']))
                        ->when($effectiveTo, fn ($query, $until) => $query->where(fn ($query) => $query->whereNull('effective_from')->orWhere('effective_from', '<=', $until)))->exists();
                    if ($overlap) {
                        throw ValidationException::withMessages(['effective_from' => 'Active rates for the same transport mode and destination must not overlap (end dates are inclusive).']);
                    }
                }
                $data['base_fare'] = $data['base_fare'] ?? '0';
                $data['rate_per_km'] = $data['rate_per_km'] ?? '0';
            }
            $saved ??= $record ? $class::whereKey($record->id)->lockForUpdate()->firstOrFail() : new $class;
            $saved->fill($data + ($record ? [] : ['is_active' => true]))->save();
            DB::table('admin_activity_logs')->insert(['admin_user_id' => $admin->id, 'action' => 'catalog.reference.saved', 'entity_type' => $class, 'entity_id' => $saved->id, 'description' => $kind.' reference '.($record ? 'updated' : 'created').'; existing relationships retained.', 'created_at' => now()]);

            return $saved;
        }, 3);
    }
}
