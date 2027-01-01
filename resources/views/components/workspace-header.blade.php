{{-- Signed-in traveler header: one row with the menu, the calendar and the account menu. --}}
@php($waiting = \App\Models\TripExpenseMember::invitationsFor(auth()->user())->count())
<header class="workspace-header-shell">
    <div class="site-container app-header">
        <x-brand :href="route('traveler.dashboard')" />
        <x-traveler-navigation :waiting="$waiting" />
    </div>
</header>
<x-phone-navigation :waiting="$waiting" />
