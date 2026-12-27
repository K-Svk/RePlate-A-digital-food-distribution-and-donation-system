<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    header('Location: ' . url('index.php'));
    exit;
}

$pageTitle = 'Login — RePlate';
$pageScripts = ['assets/js/auth.js'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="auth-layout">
  <section class="panel auth-card">
    <div class="auth-header">
      <h1>Sign In to RePlate</h1>
      <p>Access your Donor, NGO, Recipient, or Administrator dashboard.</p>
    </div>

    <div id="loginFeedback" class="form-feedback" hidden></div>

    <form id="loginForm" method="POST" action="<?= e(url('api/auth_action.php')) ?>" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="action" value="login">

      <div class="form-group">
        <label for="loginEmail">Email Address <span class="req">*</span></label>
        <input type="email" id="loginEmail" name="email" class="form-control" placeholder="you@example.com" required>
        <small class="field-error"></small>
      </div>

      <div class="form-group">
        <label for="loginPassword">Password <span class="req">*</span></label>
        <input type="password" id="loginPassword" name="password" class="form-control" placeholder="Enter your password" required>
        <small class="field-error"></small>
      </div>

      <button type="submit" class="btn btn-primary btn-block" id="loginSubmitBtn">Sign In</button>
    </form>

    <div class="auth-footer-link">
      Don't have an account? <a href="<?= e(url('register.php')) ?>">Register here</a>
    </div>
  </section>

  <aside class="panel auth-info-card">
    <h3>Demo Accounts (Seed Data)</h3>
    <p class="text-muted">If you imported the sample seed data, click any role below to fill the login form (password: <code>RePlate@123</code>):</p>
    <div class="demo-accounts-list">
      <button type="button" class="demo-account-btn" data-email="admin@replate.org">
        <strong>Administrator</strong>
        <span>admin@replate.org</span>
      </button>
      <button type="button" class="demo-account-btn" data-email="donor@greenbistro.com">
        <strong>Donor (Restaurant)</strong>
        <span>donor@greenbistro.com</span>
      </button>
      <button type="button" class="demo-account-btn" data-email="ngo@hopeplate.org">
        <strong>NGO (Verified)</strong>
        <span>ngo@hopeplate.org</span>
      </button>
      <button type="button" class="demo-account-btn" data-email="recipient@communitycare.org">
        <strong>Recipient</strong>
        <span>recipient@communitycare.org</span>
      </button>
    </div>
  </aside>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
