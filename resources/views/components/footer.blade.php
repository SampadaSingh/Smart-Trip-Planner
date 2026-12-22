<footer class="site-footer">
    <div class="site-container">
        <div class="footer-main">
            <div class="footer-brand">
                <x-brand :href="route('landing')" :light="true" />
                <p>Day-by-day trip planning for Nepal.</p>
            </div>
            <div class="footer-links">
                <a href="{{ route('geographic.explore') }}">Destinations</a>
                <a href="{{ route('treks.index') }}">Treks &amp; hikes</a>
                <a href="{{ route('packages.index') }}">Travel packages</a>
                <a href="{{ route('landing') }}#how-it-works">How it works</a>
                <a href="{{ route('privacy') }}">Privacy &amp; terms</a>
            </div>
        </div>
        <div class="footer-bottom">
            <span>&copy; {{ now()->year }} Smart Trip Planner</span>
            <span>Planning estimates only. No bookings or payments.</span>
        </div>
    </div>
</footer>
