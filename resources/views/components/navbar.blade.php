<nav class="navbar navbar-expand-lg site-navbar" aria-label="Primary navigation">
    <div class="container site-container">
        <a class="navbar-brand brand-mark" href="{{ route('landing') }}">
            <span class="brand-symbol" aria-hidden="true">S</span>
            <span>Smart <strong>Itinerary Planner</strong></span>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#primaryNavigation" aria-controls="primaryNavigation" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="primaryNavigation">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item">
                    <a class="nav-link" href="{{ route('landing') }}">Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="{{ route('landing') }}#destinations">Destinations</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="{{ route('landing') }}#how-it-works">How it works</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="{{ route('landing') }}#about">About</a>
                </li>
                @guest
                    <li class="nav-item ms-lg-2">
                        <a class="nav-link" href="{{ route('login') }}">Log in</a>
                    </li>
                    <li class="nav-item ms-lg-2 py-2 py-lg-0">
                        <a class="button button-primary button-small" href="{{ route('register') }}">Plan a trip</a>
                    </li>
                @else
                    <li class="nav-item ms-lg-2">
                        <a class="nav-link" href="{{ auth()->user()->hasRole('admin') ? route('admin.dashboard') : route('traveler.dashboard') }}">Workspace</a>
                    </li>
                    <li class="nav-item ms-lg-2 py-2 py-lg-0">
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="button button-outline button-small" type="submit">Log out</button>
                        </form>
                    </li>
                @endguest
            </ul>
        </div>
    </div>
</nav>
