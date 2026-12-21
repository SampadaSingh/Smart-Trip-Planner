@php($tone = ['draft' => 'neutral', 'planned' => 'blue', 'ongoing' => 'yellow', 'completed' => 'green', 'cancelled' => 'red'][$status] ?? 'neutral')
<x-admin.badge :tone="$tone">{{ ucfirst(str_replace('_', ' ', $status ?? 'draft')) }}</x-admin.badge>
