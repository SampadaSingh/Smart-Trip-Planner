<?php

namespace App\Http\Controllers;

use App\Models\Destination;
use App\Services\Geographic\PlaceNameNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Search-as-you-type lookup for destination pickers. The catalog holds thousands of towns and
 * villages, so forms ask for a few matches instead of rendering every destination as an option.
 */
class DestinationLookupController extends Controller
{
    public function __invoke(Request $request, PlaceNameNormalizer $normalizer): JsonResponse
    {
        $input = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'include_inactive' => ['nullable', 'boolean'],
        ]);
        $term = trim((string) ($input['q'] ?? ''));
        if ($term === '') {
            return response()->json(['data' => []]);
        }
        // Inactive destinations are only offered to administrators (for example as a parent destination).
        $inactive = ($input['include_inactive'] ?? false) && $request->user()?->is_active && $request->user()->hasRole('admin');
        $like = addcslashes($term, '%_\\');
        $norm = addcslashes($normalizer->normalize($term), '%_\\');

        $matches = Destination::query()
            ->with('parent:id,name')
            ->when(! $inactive, fn ($query) => $query->where('is_active', true))
            ->where(fn ($query) => $query->where('name', 'like', "%{$like}%")
                ->orWhere('canonical_name', 'like', "%{$like}%")
                ->when($norm !== '', fn ($q) => $q->orWhere('normalized_name', 'like', "%{$norm}%")))
            ->limit(200)
            ->get(['id', 'parent_id', 'name', 'destination_type', 'district', 'is_active']);

        $lower = mb_strtolower($term);
        $rank = fn (Destination $d) => [
            mb_strtolower($d->name) === $lower ? 0 : (str_starts_with(mb_strtolower($d->name), $lower) ? 1 : 2),
            match ($d->destination_type) {
                'city' => 0, 'town' => 1, 'village' => 3, default => 2
            },
            mb_strtolower($d->name),
        ];

        return response()->json(['data' => $matches->sortBy($rank)->take(12)->values()->map(fn (Destination $d) => [
            'id' => $d->id,
            'name' => $d->name,
            'label' => self::label($d),
        ])]);
    }

    /** "Ghandruk · Village near Kusma", "Pokhara · City" */
    public static function label(Destination $destination): string
    {
        $type = ucfirst(str_replace('_', ' ', (string) $destination->destination_type));
        $context = $destination->destination_type === 'village' && $destination->parent
            ? $type.' near '.$destination->parent->name
            : ($destination->district ? $type.', '.$destination->district : $type);

        return $destination->name.' · '.$context.($destination->is_active ? '' : ' (inactive)');
    }
}
