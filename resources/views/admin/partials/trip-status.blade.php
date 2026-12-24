@php($state = $trip->state())
<x-admin.badge :tone="['draft' => 'neutral', 'upcoming' => 'blue', 'current' => 'yellow', 'completed' => 'green'][$state] ?? 'neutral'">{{ ucfirst($state) }}</x-admin.badge>
