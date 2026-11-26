<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Log in to Smart Itinerary Planner.">
  <title>Log in — Smart Itinerary Planner</title>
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
      <a class="auth-header-link" href="signup.php">
        <span>New here?</span>
        <strong>Create account</strong>
        <i class="bi bi-arrow-right"></i>
      </a>
    </div>
  </header>

  <main class="auth-layout">
    <aside class="auth-visual" aria-label="Nepal travel photograph">
      <img src="https://images.unsplash.com/photo-1526392060635-9d6019884377?auto=format&fit=crop&w=1200&q=86" alt="Mountain village and valley in Nepal">
      <div class="auth-visual-content">
        <div class="eyebrow"><span class="eyebrow-dot"></span>Your journeys stay organized</div>
        <h2>Keep the next day clear, wherever you are.</h2>
        <p>Return to your saved places, active trips and revised itineraries.</p>
      </div>
    </aside>

    <section class="auth-panel" aria-labelledby="login-heading">
      <div class="auth-card">
        <span class="auth-card-kicker">Welcome back</span>
        <h1 id="login-heading">Log in to your account</h1>
        <p class="auth-intro">Continue planning the places, routes and days that matter to you.</p>

        <div class="auth-alert" role="status" aria-live="polite">
          <i class="bi bi-check-circle-fill"></i>
          <span>Login validated successfully. Backend authentication will connect here in the next stage.</span>
        </div>

        <form class="auth-form" novalidate>
          <div class="form-field">
            <label for="login-email">Email address</label>
            <div class="input-shell">
              <i class="bi bi-envelope"></i>
              <input id="login-email" name="email" type="email" autocomplete="email" placeholder="you@example.com" required>
            </div>
            <span class="field-error" aria-live="polite"></span>
          </div>

          <div class="form-field">
            <label for="login-password">Password</label>
            <div class="input-shell">
              <i class="bi bi-lock"></i>
              <input id="login-password" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" required>
              <button class="password-toggle" type="button" data-target="login-password" aria-label="Show password">
                <i class="bi bi-eye"></i>
              </button>
            </div>
            <span class="field-error" aria-live="polite"></span>
          </div>

          <div class="form-options">
            <label class="check-label">
              <input type="checkbox" name="remember">
              <span>Remember me</span>
            </label>
            <a class="text-link-muted" href="#password-reset">Forgot password?</a>
          </div>

          <button class="btn btn-primary auth-submit" type="submit">
            Log in
            <i class="bi bi-arrow-right"></i>
          </button>
        </form>

        <p class="auth-switch">New to Smart Itinerary? <a href="signup.php">Create an account</a></p>
      </div>
    </section>
  </main>

  <script src="assets/js/auth.js"></script>
</body>
</html>
