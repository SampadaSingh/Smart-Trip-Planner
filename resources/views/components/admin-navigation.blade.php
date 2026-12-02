<nav class="workspace-navigation" id="workspaceNavigation" data-menu-panel aria-label="Administrator navigation">
    <div class="site-container workspace-navigation-inner">
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('admin.dashboard')]) href="{{ route('admin.dashboard') }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>Dashboard</a>
        <a @class(['workspace-nav-link','is-current'=>(request()->routeIs('admin.geographic.*') && !request()->routeIs('admin.geographic.references.*'))]) href="{{ route('admin.geographic.index') }}" @if((request()->routeIs('admin.geographic.*') && !request()->routeIs('admin.geographic.references.*'))) aria-current="page" @endif>Geographic data</a>
        <a @class(['workspace-nav-link','is-current'=>request()->routeIs('admin.geographic.references.*')]) href="{{ route('admin.geographic.references.index','categories') }}" @if(request()->routeIs('admin.geographic.references.*')) aria-current="page" @endif>Planning references</a>
        @foreach (['Graph data', 'Trekking Data', 'Occasions', 'Reports'] as $label)
            <span class="workspace-nav-link is-unavailable" aria-disabled="true" title="Coming soon">{{ $label }}</span>
        @endforeach
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('account.password.*')]) href="{{ route('account.password.edit') }}" @if(request()->routeIs('account.password.*')) aria-current="page" @endif>Account security</a>
    </div>
</nav>
