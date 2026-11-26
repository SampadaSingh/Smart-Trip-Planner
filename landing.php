<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Plan personalized city and trekking itineraries across Nepal with Smart Itinerary Planner.">
  <title>Smart Itinerary Planner — Plan journeys thoughtfully</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="assets/css/public.css" rel="stylesheet">
</head>
<body>
  <header class="public-header" id="top">
    <div class="container-wide header-inner">
      <a class="brand" href="#top" aria-label="Smart Itinerary Planner home">
        <span class="brand-mark"><i class="bi bi-signpost-2-fill"></i></span>
        <span>Smart Itinerary</span>
      </a>

      <nav class="public-nav" aria-label="Main navigation">
        <a href="#destinations">Destinations</a>
        <a href="#how-it-works">How It Works</a>
        <a href="#trip-types">Trip Types</a>
        <a href="#about">About</a>
      </nav>

      <div class="header-actions">
        <a class="btn btn-ghost" href="login.php">Log in</a>
        <a class="btn btn-primary" href="signup.php">Plan a trip</a>
        <button class="btn btn-secondary btn-icon menu-toggle" type="button" aria-label="Open menu" aria-expanded="false">
          <i class="bi bi-list"></i>
        </button>
      </div>
    </div>
  </header>

  <main>
    <section class="hero" id="plan">
      <div class="container-wide hero-grid">
        <div class="hero-copy">
          <div class="eyebrow"><span class="eyebrow-dot"></span>Thoughtful travel across Nepal</div>
          <h1>Go farther, <span>plan smarter.</span></h1>
          <p>Build a personal itinerary around your interests, available time and budget — then keep your plans flexible as the journey unfolds.</p>
          <div class="hero-actions">
            <a class="btn btn-primary" href="#trip-search">
              Start planning
              <i class="bi bi-arrow-right"></i>
            </a>
            <a class="btn btn-secondary" href="#destinations">Explore destinations</a>
          </div>
          <div class="hero-proof">
            <div class="proof-avatars" aria-hidden="true">
              <img src="https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=80&q=80" alt="">
              <img src="https://images.unsplash.com/photo-1500648767791-00dcc994a43e?auto=format&fit=crop&w=80&q=80" alt="">
              <img src="https://images.unsplash.com/photo-1544005313-94ddf0286df2?auto=format&fit=crop&w=80&q=80" alt="">
            </div>
            <span>Curated destinations, clear estimates and flexible daily plans</span>
          </div>
        </div>

        <div class="hero-visual">
          <img src="https://images.unsplash.com/photo-1544735716-392fe2489ffa?auto=format&fit=crop&w=1400&q=88" alt="Mountain landscape in Nepal">
          <div class="route-preview">
            <div>
              <strong>Pokhara lakeside escape</strong>
              <span>3 days · 8 places · Est. NPR 18,400</span>
            </div>
            <span class="status"><i class="bi bi-route"></i></span>
          </div>
        </div>
      </div>
    </section>

    <section class="trip-search" id="trip-search">
      <div class="container-wide">
        <form class="trip-search-inner" id="trip-search-form">
          <div class="search-field">
            <i class="bi bi-geo-alt"></i>
            <div>
              <label for="destination">Destination</label>
              <input id="destination" name="destination" type="text" placeholder="Where are you going?" autocomplete="off">
            </div>
          </div>
          <div class="search-field">
            <i class="bi bi-calendar3"></i>
            <div>
              <label for="travel-date">Start date</label>
              <input id="travel-date" name="travel-date" type="date">
            </div>
          </div>
          <div class="search-field">
            <i class="bi bi-person"></i>
            <div>
              <label for="traveler-count">Travelers</label>
              <select id="traveler-count" name="traveler-count">
                <option value="1">1 traveler</option>
                <option value="2">2 travelers</option>
                <option value="3">3 travelers</option>
                <option value="4">4+ travelers</option>
              </select>
            </div>
          </div>
          <button class="btn btn-primary" type="submit">
            Find a trip
            <i class="bi bi-arrow-right"></i>
          </button>
        </form>
      </div>
    </section>

    <section class="section" id="destinations">
      <div class="container-wide">
        <div class="section-heading">
          <div>
            <span class="section-kicker">Featured places</span>
            <h2>Choose where the journey begins</h2>
          </div>
          <a class="text-link" href="#destinations">View all destinations <i class="bi bi-arrow-right"></i></a>
        </div>

        <div class="destination-grid">
          <a class="destination-card" href="#destination-kathmandu">
            <img src="https://images.unsplash.com/photo-1605640840605-14ac1855827b?auto=format&fit=crop&w=1000&q=84" alt="Heritage architecture in Kathmandu">
            <div class="destination-content">
              <h3>Kathmandu Valley</h3>
              <p>Culture · Heritage · 18 attractions</p>
            </div>
          </a>
          <a class="destination-card" href="#destination-pokhara">
            <img src="https://images.unsplash.com/photo-1533130061792-64b345e4a833?auto=format&fit=crop&w=900&q=84" alt="Lake and mountains in Pokhara">
            <div class="destination-content">
              <h3>Pokhara</h3>
              <p>Lakes · Viewpoints · Nature</p>
            </div>
          </a>
          <a class="destination-card" href="#destination-bhaktapur">
            <img src="https://images.unsplash.com/photo-1579528081788-6e59a4eb6e6d?auto=format&fit=crop&w=900&q=84" alt="Historic square in Nepal">
            <div class="destination-content">
              <h3>Bhaktapur</h3>
              <p>Old town · Crafts · Food</p>
            </div>
          </a>
        </div>
      </div>
    </section>

    <section class="section section-soft" id="how-it-works">
      <div class="container-wide">
        <div class="section-heading">
          <div>
            <span class="section-kicker">How it works</span>
            <h2>From ideas to a clear daily plan</h2>
          </div>
        </div>

        <div class="workflow-grid">
          <article class="workflow-step">
            <span class="step-number">01</span>
            <h3>Tell us what matters</h3>
            <p>Choose dates, interests, daily availability and the budget you are comfortable with.</p>
          </article>
          <article class="workflow-step">
            <span class="step-number">02</span>
            <h3>Shape the right route</h3>
            <p>See suitable places ranked around your preferences, then optimize the order of visits.</p>
          </article>
          <article class="workflow-step">
            <span class="step-number">03</span>
            <h3>Plan each day</h3>
            <p>View arrival times, travel legs, breaks and estimated costs in one practical itinerary.</p>
          </article>
        </div>
      </div>
    </section>

    <section class="section" id="about">
      <div class="container-wide experience-grid">
        <div class="itinerary-preview" aria-label="Example itinerary preview">
          <div class="preview-head">
            <strong>Pokhara · Day 2</strong>
            <span class="preview-date">Tuesday, 14 April</span>
          </div>
          <div class="preview-route">
            <div class="preview-stop">
              <time>08:30</time>
              <div>
                <strong>World Peace Pagoda</strong>
                <small>Viewpoint · 75 min visit</small>
              </div>
              <span class="duration">Est. 45 min</span>
            </div>
            <div class="preview-stop">
              <time>10:15</time>
              <div>
                <strong>Lakeside lunch</strong>
                <small>Meal break · Phewa area</small>
              </div>
              <span class="duration">Est. 60 min</span>
            </div>
            <div class="preview-stop">
              <time>12:00</time>
              <div>
                <strong>International Mountain Museum</strong>
                <small>Museum · 90 min visit</small>
              </div>
              <span class="duration">Est. 18 min</span>
            </div>
            <div class="preview-stop">
              <time>15:00</time>
              <div>
                <strong>Phewa Lake sunset</strong>
                <small>Nature · Flexible visit</small>
              </div>
              <span class="duration">Est. 25 min</span>
            </div>
          </div>
        </div>

        <div class="experience-copy">
          <span class="section-kicker">More than a saved checklist</span>
          <h2>A plan that makes room for the journey</h2>
          <p>Move between an itinerary, map and calendar while keeping the important details visible — route order, opening hours, daily pace and estimated costs.</p>
          <div class="feature-list">
            <div class="feature-item"><i class="bi bi-stars"></i><span>Personalized attraction rankings</span></div>
            <div class="feature-item"><i class="bi bi-diagram-3"></i><span>Optimized stops and supported routes</span></div>
            <div class="feature-item"><i class="bi bi-wallet2"></i><span>Clear estimated expenses</span></div>
            <div class="feature-item"><i class="bi bi-arrow-repeat"></i><span>Flexible replanning when plans change</span></div>
          </div>
          <a class="btn btn-primary" href="#plan">Create my itinerary <i class="bi bi-arrow-right"></i></a>
        </div>
      </div>
    </section>

    <section class="section section-soft" id="trip-types">
      <div class="container-wide">
        <div class="section-heading">
          <div>
            <span class="section-kicker">Plan your way</span>
            <h2>Designed for every kind of Nepal journey</h2>
          </div>
        </div>
        <div class="trip-types">
          <article class="trip-type">
            <i class="bi bi-buildings"></i>
            <h3>City travel</h3>
            <p>Heritage, museums, food and viewpoints in a structured daily plan.</p>
          </article>
          <article class="trip-type">
            <i class="bi bi-bus-front"></i>
            <h3>Intercity trips</h3>
            <p>Move between cities with supported travel segments and optional stops.</p>
          </article>
          <article class="trip-type">
            <i class="bi bi-trees"></i>
            <h3>Hiking days</h3>
            <p>Pair trailheads and outdoor stops with practical walking limits.</p>
          </article>
          <article class="trip-type">
            <i class="bi bi-signpost-split"></i>
            <h3>Trekking routes</h3>
            <p>Follow verified stages, rest points and overnight-stop options.</p>
          </article>
        </div>
      </div>
    </section>

    <section class="section">
      <div class="container-wide faq-grid">
        <div>
          <span class="section-kicker">Good to know</span>
          <h2>Before you go</h2>
          <p>Clear planning information, including where estimates or map data are limited.</p>
        </div>
        <div class="faq-list">
          <article class="faq-item open">
            <button class="faq-question" type="button" aria-expanded="true">
              Does Smart Itinerary Planner book hotels or tickets?
              <i class="bi bi-plus-lg"></i>
            </button>
            <div class="faq-answer">No. It helps you choose places, build and optimize an itinerary, estimate costs and track your own progress. You arrange and pay for travel services independently.</div>
          </article>
          <article class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
              Are all costs and routes guaranteed?
              <i class="bi bi-plus-lg"></i>
            </button>
            <div class="faq-answer">No. Costs are estimates based on configured assumptions, and route information depends on supported and verified data. The interface clearly labels unavailable or approximate information.</div>
          </article>
          <article class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
              Can I change my itinerary during a trip?
              <i class="bi bi-plus-lg"></i>
            </button>
            <div class="faq-answer">Yes. You can update progress manually, report a delay or disruption and review a revised remaining itinerary while preserving completed activities and earlier versions.</div>
          </article>
        </div>
      </div>
    </section>

    <section class="cta-section">
      <div class="container-wide">
        <div class="cta-panel">
          <div>
            <h2>Your next journey starts with a good plan.</h2>
            <p>Create a practical itinerary for the places you want to experience.</p>
          </div>
          <a class="btn" href="#trip-search">Plan a trip <i class="bi bi-arrow-right"></i></a>
        </div>
      </div>
    </section>
  </main>

  <footer class="public-footer">
    <div class="container-wide footer-main">
      <div class="footer-about">
        <a class="brand" href="#top">
          <span class="brand-mark"><i class="bi bi-signpost-2-fill"></i></span>
          <span>Smart Itinerary</span>
        </a>
        <p>Thoughtful trip planning for city breaks, outdoor days and selected trekking journeys across Nepal.</p>
      </div>
      <div class="footer-column">
        <h3>Explore</h3>
        <a href="#destinations">Destinations</a>
        <a href="#trip-types">Trip types</a>
        <a href="#how-it-works">How it works</a>
      </div>
      <div class="footer-column">
        <h3>Planner</h3>
        <a href="#plan">Create a trip</a>
        <a href="#about">About the product</a>
        <a href="#top">Help and FAQ</a>
      </div>
      <div class="footer-column">
        <h3>Legal</h3>
        <a href="#privacy">Privacy</a>
        <a href="#terms">Terms</a>
        <a href="login.php">Log in</a>
      </div>
    </div>
    <div class="container-wide footer-bottom">
      <span>© 2026 Smart Itinerary Planner</span>
      <span>Planning estimates · No booking or payment services</span>
    </div>
  </footer>

  <div class="toast" id="demo-toast" role="status" aria-live="polite">
    <i class="bi bi-check-circle-fill"></i>
    <span id="demo-toast-text"></span>
  </div>

  <script src="assets/js/public.js"></script>
</body>
</html>
