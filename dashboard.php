<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Your Smart Itinerary Planner travel dashboard.">
  <title>Your trips — Smart Itinerary Planner</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="assets/css/public.css" rel="stylesheet">
  <link href="assets/css/dashboard.css" rel="stylesheet">
</head>
<body class="workspace-page">
  <header class="public-header workspace-header">
    <div class="container-wide header-inner">
      <a class="brand" href="landing.php" aria-label="Smart Itinerary Planner home">
        <span class="brand-mark"><i class="bi bi-signpost-2-fill"></i></span>
        <span>Smart Itinerary</span>
      </a>

      <nav class="workspace-nav" id="workspace-nav" aria-label="Traveler navigation">
        <a class="active" href="#overview" aria-current="page">Overview</a>
        <a href="#trips">My trips</a>
        <a href="#saved">Saved places</a>
        <a href="#discover">Explore</a>
      </nav>

      <div class="workspace-actions">
        <button class="btn btn-primary new-trip-trigger" type="button" data-open-dialog="new-trip-dialog">
          <i class="bi bi-plus-lg"></i> Plan a trip
        </button>
        <button class="workspace-avatar" type="button" aria-label="View sample traveler profile" data-open-dialog="profile-dialog">AR</button>
        <button class="btn btn-secondary btn-icon workspace-menu-toggle" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="workspace-nav">
          <i class="bi bi-list"></i>
        </button>
      </div>
    </div>
  </header>

  <main id="overview">
    <section class="workspace-intro container-wide">
      <div>
        <p class="workspace-overline"><span class="demo-dot"></span>Traveler workspace <span class="demo-label">Sample account</span></p>
        <h1>Good morning, Aarav <span aria-hidden="true">☀</span></h1>
        <p class="intro-subtitle">A little planning now leaves more room for the moments that surprise you.</p>
      </div>
      <div class="intro-date">
        <i class="bi bi-calendar3"></i>
        <span>Monday, 23 November 2026</span>
      </div>
    </section>

    <section class="container-wide featured-trip-section" aria-labelledby="featured-trip-title">
      <div class="featured-trip">
        <img src="https://images.unsplash.com/photo-1533130061792-64b345e4a833?auto=format&fit=crop&w=1400&q=88" alt="Phewa Lake and the Annapurna range near Pokhara">
        <div class="featured-shade"></div>
        <div class="featured-content">
          <div class="featured-tags">
            <span class="trip-status"><i class="bi bi-sparkle"></i> Next trip</span>
            <span class="sample-tag">Sample itinerary</span>
          </div>
          <p class="featured-location"><i class="bi bi-geo-alt-fill"></i> Gandaki Province · Nepal</p>
          <h2 id="featured-trip-title">Pokhara, at your own pace</h2>
          <div class="featured-details">
            <span><i class="bi bi-calendar3"></i> 12 – 15 December 2026</span>
            <span><i class="bi bi-signpost"></i> 4 days</span>
            <span><i class="bi bi-geo"></i> 6 planned stops</span>
          </div>
          <div class="featured-bottom">
            <span class="estimated-cost"><small>Estimated trip budget</small><strong>NPR 18,400</strong></span>
            <button class="btn btn-light" type="button" data-open-dialog="itinerary-dialog">View itinerary <i class="bi bi-arrow-up-right"></i></button>
          </div>
        </div>
      </div>
    </section>

    <section class="container-wide workspace-section" id="trips">
      <div class="section-heading workspace-section-heading">
        <div>
          <span class="section-kicker">Your plans</span>
          <h2>Trips on your horizon</h2>
        </div>
        <button class="text-link text-button" type="button" data-open-dialog="new-trip-dialog">Create a new trip <i class="bi bi-arrow-right"></i></button>
      </div>

      <div class="trip-list" id="trip-list">
        <article class="trip-list-item">
          <div class="trip-list-image">
            <img src="https://images.unsplash.com/photo-1533130061792-64b345e4a833?auto=format&fit=crop&w=320&q=78" alt="">
          </div>
          <div class="trip-list-info">
            <div class="trip-list-title">
              <h3>Pokhara, at your own pace</h3>
              <span class="mini-status mini-status-green">Upcoming</span>
            </div>
            <p><i class="bi bi-calendar3"></i> 12 – 15 Dec <span class="detail-separator">·</span> City / General</p>
          </div>
          <div class="trip-list-cost"><small>Estimated</small><strong>NPR 18,400</strong></div>
          <button class="icon-action trip-open" type="button" aria-label="View Pokhara itinerary" data-open-dialog="itinerary-dialog"><i class="bi bi-arrow-up-right"></i></button>
        </article>
        <article class="trip-list-item">
          <div class="trip-list-image trip-image-heritage">
            <img src="https://images.unsplash.com/photo-1605640840605-14ac1855827b?auto=format&fit=crop&w=320&q=78" alt="">
          </div>
          <div class="trip-list-info">
            <div class="trip-list-title">
              <h3>Heritage days in the valley</h3>
              <span class="mini-status mini-status-blue">Draft</span>
            </div>
            <p><i class="bi bi-calendar3"></i> 5 – 7 Jan <span class="detail-separator">·</span> City / General</p>
          </div>
          <div class="trip-list-cost"><small>Budget</small><strong>Not set</strong></div>
          <button class="icon-action trip-open" type="button" aria-label="Continue Kathmandu draft" data-open-dialog="new-trip-dialog"><i class="bi bi-arrow-up-right"></i></button>
        </article>
      </div>
      <p class="demo-caption"><i class="bi bi-info-circle"></i> Example trips and costs are sample data for this frontend demonstration.</p>
    </section>

    <section class="container-wide lower-grid">
      <div class="saved-section" id="saved">
        <div class="section-heading workspace-section-heading">
          <div>
            <span class="section-kicker">Your collection</span>
            <h2>Saved for later</h2>
          </div>
          <a class="text-link" href="#discover">Explore places <i class="bi bi-arrow-right"></i></a>
        </div>
        <div class="saved-list" id="saved-list">
          <article class="saved-place">
            <img src="https://images.unsplash.com/photo-1579528081788-6e59a4eb6e6d?auto=format&fit=crop&w=180&q=75" alt="Bhaktapur Durbar Square">
            <div><strong>Bhaktapur Durbar Square</strong><span>Heritage · Bhaktapur</span></div>
            <button class="save-toggle saved" type="button" aria-label="Remove Bhaktapur Durbar Square from saved places" aria-pressed="true"><i class="bi bi-bookmark-heart-fill"></i></button>
          </article>
          <article class="saved-place">
            <img src="https://images.unsplash.com/photo-1528127269322-539801943592?auto=format&fit=crop&w=180&q=75" alt="Himalayan trekking village">
            <div><strong>Ghandruk village walk</strong><span>Village · Annapurna region</span></div>
            <button class="save-toggle saved" type="button" aria-label="Remove Ghandruk village walk from saved places" aria-pressed="true"><i class="bi bi-bookmark-heart-fill"></i></button>
          </article>
        </div>
      </div>

      <aside class="workspace-note">
        <span class="note-icon"><i class="bi bi-compass"></i></span>
        <span class="section-kicker">A helpful reminder</span>
        <h2>Plans are a starting point.</h2>
        <p>Route details and costs are estimates based on sample assumptions. Check local conditions and opening times as your trip gets closer.</p>
        <a href="landing.php#how-it-works">How planning works <i class="bi bi-arrow-right"></i></a>
      </aside>
    </section>

    <section class="container-wide workspace-section discover-section" id="discover">
      <div class="section-heading workspace-section-heading discover-heading">
        <div>
          <span class="section-kicker">A place to begin</span>
          <h2>Find your next favorite place</h2>
        </div>
        <label class="destination-search">
          <i class="bi bi-search"></i>
          <span class="visually-hidden">Search sample destinations</span>
          <input id="destination-search" type="search" placeholder="Search destinations">
        </label>
      </div>
      <div class="destination-filters" role="group" aria-label="Filter destinations by trip type">
        <button class="filter-chip active" type="button" data-filter="all" aria-pressed="true">All places</button>
        <button class="filter-chip" type="button" data-filter="city" aria-pressed="false">City</button>
        <button class="filter-chip" type="button" data-filter="nature" aria-pressed="false">Nature</button>
        <button class="filter-chip" type="button" data-filter="trekking" aria-pressed="false">Trekking</button>
      </div>
      <div class="discovery-grid" id="discovery-grid">
        <article class="discovery-card" data-type="city" data-name="Patan">
          <a class="discovery-image" href="#patan" data-place="Patan">
            <img src="https://images.unsplash.com/photo-1605640840605-14ac1855827b?auto=format&fit=crop&w=600&q=82" alt="Historic temples and architecture in Kathmandu Valley">
            <span class="place-kind">Culture &amp; heritage</span>
          </a>
          <div class="discovery-card-info"><div><h3>Patan</h3><span>Lalitpur · City</span></div><button class="save-toggle" type="button" aria-label="Save Patan" aria-pressed="false"><i class="bi bi-bookmark"></i></button></div>
        </article>
        <article class="discovery-card" data-type="nature" data-name="Pokhara">
          <a class="discovery-image" href="#pokhara" data-place="Pokhara">
            <img src="https://images.unsplash.com/photo-1533130061792-64b345e4a833?auto=format&fit=crop&w=600&q=82" alt="Phewa Lake surrounded by mountains in Pokhara">
            <span class="place-kind">Lake &amp; viewpoints</span>
          </a>
          <div class="discovery-card-info"><div><h3>Pokhara</h3><span>Kaski · Nature</span></div><button class="save-toggle" type="button" aria-label="Save Pokhara" aria-pressed="false"><i class="bi bi-bookmark"></i></button></div>
        </article>
        <article class="discovery-card" data-type="trekking" data-name="Annapurna foothills">
          <a class="discovery-image" href="#annapurna" data-place="Annapurna foothills">
            <img src="https://images.unsplash.com/photo-1528127269322-539801943592?auto=format&fit=crop&w=600&q=82" alt="Mountain foothills and village along a trekking route">
            <span class="place-kind">Selected trek</span>
          </a>
          <div class="discovery-card-info"><div><h3>Annapurna foothills</h3><span>Curated stages · Trekking</span></div><button class="save-toggle" type="button" aria-label="Save Annapurna foothills" aria-pressed="false"><i class="bi bi-bookmark"></i></button></div>
        </article>
      </div>
      <p class="empty-search" id="empty-search" hidden>No sample destinations match your search.</p>
    </section>
  </main>

  <footer class="public-footer workspace-footer">
    <div class="container-wide footer-main">
      <div class="footer-about">
        <a class="brand" href="landing.php">
          <span class="brand-mark"><i class="bi bi-signpost-2-fill"></i></span>
          <span>Smart Itinerary</span>
        </a>
        <p>Plan places, routes, days and estimated costs — not bookings or payments.</p>
      </div>
      <div class="footer-column"><h3>Your planner</h3><a href="#trips">My trips</a><a href="#saved">Saved places</a><a href="#discover">Explore</a></div>
      <div class="footer-column"><h3>Learn more</h3><a href="landing.php#how-it-works">How it works</a><a href="landing.php#trip-types">Trip types</a></div>
      <div class="footer-column"><h3>Account</h3><a href="login.php">Log in</a><a href="signup.php">Create account</a></div>
    </div>
    <div class="container-wide footer-bottom"><span>© 2026 Smart Itinerary Planner</span><span>Traveler dashboard · Sample data</span></div>
  </footer>

  <dialog class="workspace-dialog" id="new-trip-dialog" aria-labelledby="new-trip-title">
    <form class="dialog-form" id="new-trip-form">
      <div class="dialog-head">
        <div><span class="section-kicker">Frontend demonstration</span><h2 id="new-trip-title">Start a trip plan</h2></div>
        <button class="dialog-close" type="button" data-close-dialog aria-label="Close"><i class="bi bi-x-lg"></i></button>
      </div>
      <p class="dialog-description">Create a local sample draft. It will not be sent to a server or saved permanently.</p>
      <label class="dialog-field">Trip name<input name="title" type="text" placeholder="e.g. A weekend in Patan" required></label>
      <label class="dialog-field">Destination<input name="destination" type="text" placeholder="Where would you like to go?" required></label>
      <div class="dialog-fields-row">
        <label class="dialog-field">Start date<input name="start_date" type="date" required></label>
        <label class="dialog-field">Trip type<select name="trip_type"><option>City / General</option><option>Intercity</option><option>Hiking</option><option>Trekking</option></select></label>
      </div>
      <div class="dialog-actions"><button class="btn btn-secondary" type="button" data-close-dialog>Cancel</button><button class="btn btn-primary" type="submit">Create sample draft <i class="bi bi-arrow-right"></i></button></div>
    </form>
  </dialog>

  <dialog class="workspace-dialog itinerary-dialog" id="itinerary-dialog" aria-labelledby="itinerary-title">
    <div class="dialog-head">
      <div><span class="section-kicker">Sample itinerary · Day 1</span><h2 id="itinerary-title">A day around Pokhara</h2></div>
      <button class="dialog-close" type="button" data-close-dialog aria-label="Close"><i class="bi bi-x-lg"></i></button>
    </div>
    <p class="dialog-description">An illustrative schedule only. Times, routes and costs are not live or guaranteed.</p>
    <ol class="dialog-itinerary">
      <li><time>08:30</time><div><strong>World Peace Pagoda</strong><span>Viewpoint · about 75 minutes</span></div></li>
      <li><time>11:00</time><div><strong>Phewa Lakeside</strong><span>Flexible lunch and lake-side break</span></div></li>
      <li><time>14:00</time><div><strong>International Mountain Museum</strong><span>Museum · about 90 minutes</span></div></li>
      <li><time>16:30</time><div><strong>Return to Lakeside</strong><span>Supported route information unavailable in this demo</span></div></li>
    </ol>
    <div class="dialog-actions"><button class="btn btn-primary" type="button" data-close-dialog>Done</button></div>
  </dialog>

  <dialog class="workspace-dialog" id="place-dialog" aria-labelledby="place-dialog-title">
    <div class="dialog-head">
      <div><span class="section-kicker">Sample destination</span><h2 id="place-dialog-title">Explore a place</h2></div>
      <button class="dialog-close" type="button" data-close-dialog aria-label="Close"><i class="bi bi-x-lg"></i></button>
    </div>
    <p class="dialog-description" id="place-dialog-description">Sample destination information for the frontend demonstration. Availability and route details are not live.</p>
    <div class="dialog-actions">
      <button class="btn btn-secondary" type="button" data-close-dialog>Close</button>
      <button class="btn btn-primary" type="button" id="place-add-to-trip">Add to a trip <i class="bi bi-arrow-right"></i></button>
    </div>
  </dialog>

  <dialog class="workspace-dialog" id="profile-dialog" aria-labelledby="profile-dialog-title">
    <div class="dialog-head">
      <div><span class="section-kicker">Sample account</span><h2 id="profile-dialog-title">Aarav Rai</h2></div>
      <button class="dialog-close" type="button" data-close-dialog aria-label="Close"><i class="bi bi-x-lg"></i></button>
    </div>
    <p class="dialog-description">Traveler profile preview · Preferences and account data are not connected in this frontend demonstration.</p>
    <div class="profile-preferences"><span>Preferred currency <strong>NPR</strong></span><span>Travel pace <strong>Balanced</strong></span></div>
    <div class="dialog-actions">
      <button class="btn btn-secondary" type="button" data-close-dialog>Close</button>
      <a class="btn btn-primary" href="login.php">Go to login <i class="bi bi-arrow-right"></i></a>
    </div>
  </dialog>

  <div class="toast" id="workspace-toast" role="status" aria-live="polite"><i class="bi bi-check-circle-fill"></i><span id="workspace-toast-text"></span></div>
  <script src="assets/js/dashboard.js"></script>
</body>
</html>
