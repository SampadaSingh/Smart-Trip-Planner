<nav class="workspace-navigation" id="workspaceNavigation" data-menu-panel aria-label="Administrator navigation">
    <div class="site-container workspace-navigation-inner">
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('admin.dashboard')]) href="{{ route('admin.dashboard') }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>Dashboard</a>
        <a @class(['workspace-nav-link','is-current'=>request()->routeIs('admin.geographic.index', 'admin.geographic.attractions.*', 'admin.geographic.sources.*')]) href="{{ route('admin.geographic.index') }}" @if(request()->routeIs('admin.geographic.index', 'admin.geographic.attractions.*', 'admin.geographic.sources.*')) aria-current="page" @endif>Geographic data</a>
        <a @class(['workspace-nav-link','is-current'=>request()->routeIs('admin.geographic.quality.*')]) href="{{ route('admin.geographic.quality.index') }}" @if(request()->routeIs('admin.geographic.quality.*')) aria-current="page" @endif>Quality audit</a>
        <a @class(['workspace-nav-link','is-current'=>request()->routeIs('admin.geographic.reviews.*')]) href="{{ route('admin.geographic.reviews.index') }}" @if(request()->routeIs('admin.geographic.reviews.*')) aria-current="page" @endif>Review queue</a>
        <a @class(['workspace-nav-link','is-current'=>request()->routeIs('admin.geographic.duplicates.*')]) href="{{ route('admin.geographic.duplicates.index') }}" @if(request()->routeIs('admin.geographic.duplicates.*')) aria-current="page" @endif>Duplicates</a>
        <a @class(['workspace-nav-link','is-current'=>request()->routeIs('admin.geographic.references.*')]) href="{{ route('admin.geographic.references.index','categories') }}" @if(request()->routeIs('admin.geographic.references.*')) aria-current="page" @endif>Planning references</a>
        <a @class(['workspace-nav-link', 'is-current' => request()->routeIs('account.password.*')]) href="{{ route('account.password.edit') }}" @if(request()->routeIs('account.password.*')) aria-current="page" @endif>Account security</a>
    </div>
</nav>
