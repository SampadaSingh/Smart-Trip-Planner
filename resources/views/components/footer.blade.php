<footer class="site-footer">
    <div class="site-container">
        <div class="footer-main">
            <div class="footer-brand">
                <x-brand :href="route('landing')" :light="true" />
                <p>Thoughtful routes. More meaningful days.</p>
            </div>
            <div class="footer-links">
                <a href="{{ route('landing') }}#how-it-works">How it works</a>
                <a href="{{ route('landing') }}#destinations">Destinations</a>
                <a href="{{ route('privacy') }}">Privacy &amp; terms</a>
            </div>
        </div>
        <div class="footer-bottom">
            <span>&copy; {{ now()->year }} Smart Itinerary Planner</span>
            <span>Planning estimates only. No bookings or payments.</span>
        </div>
    </div>
</footer>
