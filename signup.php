<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Create a Smart Itinerary Planner account.">
  <title>Create account — Smart Itinerary Planner</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="assets/css/public.css" rel="stylesheet">
  <link href="assets/css/auth.css" rel="stylesheet">
</head>
<body class="auth-page">
  <header class="auth-header">
    <div class="container-wide auth-header-inner">
      <a class="brand" href="landing.php" aria-label="Smart Itinerary Planner home">
        <span class="brand-mark"><i class="bi bi-signpost-2-fill"></i></span>
        <span>Smart Itinerary</span>
      </a>
      <a class="auth-header-link" href="login.php">
        <span>Already have an account?</span>
        <strong>Log in</strong>
        <i class="bi bi-arrow-right"></i>
      </a>
    </div>
  </header>

  <main class="auth-layout">
    <aside class="auth-visual" aria-label="Trekking trail in Nepal">
      <img src="https://images.unsplash.com/photo-1528127269322-539801943592?auto=format&fit=crop&w=1200&q=86" alt="Traveler overlooking a mountain landscape">
      <div class="auth-visual-content">
        <div class="eyebrow"><span class="eyebrow-dot"></span>Plan a trip at your pace</div>
        <h2>From the first place to the final day.</h2>
        <p>Save destinations, shape preferences and build your itinerary in one place.</p>
      </div>
    </aside>

    <section class="auth-panel" aria-labelledby="signup-heading">
      <div class="auth-card">
        <span class="auth-card-kicker">Create account</span>
        <h1 id="signup-heading">Start planning smarter</h1>
        <p class="auth-intro">Set up a traveler account for your upcoming journeys.</p>

        <div class="auth-alert" role="status" aria-live="polite">
          <i class="bi bi-check-circle-fill"></i>
          <span>Account details validated successfully. Registration will connect to the backend in the next stage.</span>
        </div>

        <form class="auth-form" novalidate>
          <div class="signup-grid">
            <div class="form-field">
              <label for="signup-name">Full name</label>
              <div class="input-shell">
                <i class="bi bi-person"></i>
                <input id="signup-name" name="full_name" type="text" autocomplete="name" placeholder="Your name" required>
              </div>
              <span class="field-error" aria-live="polite"></span>
            </div>

            <div class="form-field">
              <label for="signup-email">Email address</label>
              <div class="input-shell">
                <i class="bi bi-envelope"></i>
                <input id="signup-email" name="email" type="email" autocomplete="email" placeholder="you@example.com" required>
              </div>
              <span class="field-error" aria-live="polite"></span>
            </div>
          </div>

          <div class="form-field">
            <label for="signup-password">Password</label>
            <div class="input-shell">
              <i class="bi bi-lock"></i>
              <input id="signup-password" name="password" type="password" autocomplete="new-password" placeholder="At least 8 characters" required>
              <button class="password-toggle" type="button" data-target="signup-password" aria-label="Show password">
                <i class="bi bi-eye"></i>
              </button>
            </div>
            <span class="field-error" aria-live="polite"></span>
          </div>

          <div class="password-strength" data-level="0" aria-label="Password strength">
            <span></span><span></span><span></span><span></span>
          </div>

          <div class="form-field">
            <label for="signup-confirm">Confirm password</label>
            <div class="input-shell">
              <i class="bi bi-shield-check"></i>
              <input id="signup-confirm" name="confirm_password" type="password" autocomplete="new-password" placeholder="Repeat your password" required>
              <button class="password-toggle" type="button" data-target="signup-confirm" aria-label="Show password">
                <i class="bi bi-eye"></i>
              </button>
            </div>
            <span class="field-error" aria-live="polite"></span>
          </div>

          <label class="check-label terms-check">
            <input type="checkbox" name="terms" required>
            <span>I agree to the <a class="text-link-muted" href="#terms">Terms</a> and <a class="text-link-muted" href="#privacy">Privacy Policy</a>.</span>
          </label>
          <span class="field-error terms-error" aria-live="polite"></span>

          <button class="btn btn-primary auth-submit" type="submit">
            Create account
            <i class="bi bi-arrow-right"></i>
          </button>
        </form>

        <p class="auth-switch">Already have an account? <a href="login.php">Log in</a></p>
      </div>
    </section>
  </main>

  <script src="assets/js/auth.js"></script>
</body>
</html>
