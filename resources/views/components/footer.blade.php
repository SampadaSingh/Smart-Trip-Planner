<footer class="site-footer">
    <div class="container site-container">
        <div class="footer-main">
            <div class="footer-brand">
                <a class="brand-mark brand-mark-light" href="{{ route('landing') }}">
                    <span class="brand-symbol" aria-hidden="true">S</span>
                    <span>Smart <strong>Itinerary Planner</strong></span>
                </a>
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
