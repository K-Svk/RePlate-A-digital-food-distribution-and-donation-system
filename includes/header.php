<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

$pdo = get_db_connection();
sync_expired_donations($pdo);

$currentUser = current_user();
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$unreadCount = $currentUser ? get_unread_notification_count($pdo, (int)$currentUser['user_id']) : 0;
$flash = get_flash();
$pageTitle = $pageTitle ?? APP_NAME . ' — ' . APP_TAGLINE;
$csrfToken = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e($csrfToken) ?>">
  <meta name="base-url" content="<?= e(app_base_url()) ?>">
  <title><?= e($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body data-user-role="<?= e($currentUser['user_type'] ?? 'guest') ?>">
  <header class="site-header">
    <div class="container header-inner">
      <a href="<?= e(url('index.php')) ?>" class="brand-logo" aria-label="RePlate Home">
        <span class="logo-mark">
          <svg viewBox="0 0 40 40" width="36" height="36" aria-hidden="true">
            <circle cx="20" cy="20" r="18" fill="#14532d"/>
            <circle cx="20" cy="20" r="13" fill="none" stroke="#86efac" stroke-width="2" stroke-dasharray="58 14"/>
            <path d="M14 23c0-7 6-12 14-12 0 7-5 12-12 12-.7 0-1.4 0-2-.1z" fill="#fbbf24"/>
            <path d="M15 24c3-3 7-6 11-8" stroke="#14532d" stroke-width="1.8" stroke-linecap="round" fill="none"/>
          </svg>
        </span>
        <span class="brand-text">
          <strong>RePlate</strong>
          <small>Food Rescue Network</small>
        </span>
      </a>

      <button type="button" class="nav-toggle" id="navToggle" aria-label="Toggle navigation" aria-expanded="false">
        <span></span><span></span><span></span>
      </button>

      <nav class="main-nav" id="mainNav" aria-label="Primary Navigation">
        <ul class="nav-list">
          <?php if ($currentUser): ?>
            <li>
              <a href="<?= e(url('index.php')) ?>" class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>">
                Dashboard
              </a>
            </li>
          <?php else: ?>
            <li>
              <a href="<?= e(url('register.php')) ?>" class="nav-link <?= $currentPage === 'register.php' ? 'active' : '' ?>">
                User Registration
              </a>
            </li>
          <?php endif; ?>
          <li>
            <a href="<?= e(url('donations.php')) ?>" class="nav-link <?= in_array($currentPage, ['donations.php', 'donation_detail.php'], true) ? 'active' : '' ?>">
              Available Donations
            </a>
          </li>

          <?php if ($currentUser): ?>
            <?php if ($currentUser['user_type'] === 'donor'): ?>
              <li>
                <a href="<?= e(url('add_donation.php')) ?>" class="nav-link <?= $currentPage === 'add_donation.php' ? 'active' : '' ?>">
                  Add Food Donation
                </a>
              </li>
              <li>
                <a href="<?= e(url('my_donations.php')) ?>" class="nav-link <?= in_array($currentPage, ['my_donations.php', 'edit_donation.php'], true) ? 'active' : '' ?>">
                  My Donations
                </a>
              </li>
            <?php endif; ?>

            <?php if (in_array($currentUser['user_type'], ['donor', 'ngo', 'recipient'], true)): ?>
              <li>
                <a href="<?= e(url('requests.php')) ?>" class="nav-link <?= $currentPage === 'requests.php' ? 'active' : '' ?>">
                  Donation Requests
                </a>
              </li>
              <li>
                <a href="<?= e(url('tracking.php')) ?>" class="nav-link <?= $currentPage === 'tracking.php' ? 'active' : '' ?>">
                  Tracking
                </a>
              </li>
            <?php endif; ?>

            <?php if ($currentUser['user_type'] === 'admin'): ?>
              <li>
                <a href="<?= e(url('admin.php')) ?>" class="nav-link <?= $currentPage === 'admin.php' ? 'active' : '' ?>">
                  Admin Portal
                </a>
              </li>
            <?php endif; ?>

            <li>
              <a href="<?= e(url('history.php')) ?>" class="nav-link <?= $currentPage === 'history.php' ? 'active' : '' ?>">
                Donation History
              </a>
            </li>
            <li>
              <a href="<?= e(url('profile.php')) ?>" class="nav-link <?= $currentPage === 'profile.php' ? 'active' : '' ?>">
                Profile
                <?php if ($unreadCount > 0): ?>
                  <span class="nav-badge" title="Unread notifications"><?= (int)$unreadCount ?></span>
                <?php endif; ?>
              </a>
            </li>
            <li>
              <a href="<?= e(url('complaints.php')) ?>" class="nav-link <?= $currentPage === 'complaints.php' ? 'active' : '' ?>">
                Support
              </a>
            </li>
          <?php endif; ?>
        </ul>

        <div class="nav-actions">
          <?php if ($currentUser): ?>
            <div class="user-pill">
              <span class="user-role-tag"><?= e(role_label($currentUser['user_type'])) ?></span>
              <span class="user-name-short"><?= e($currentUser['full_name']) ?></span>
            </div>
            <a href="<?= e(url('logout.php')) ?>" class="btn btn-outline btn-sm">Logout</a>
          <?php else: ?>
            <a href="<?= e(url('login.php')) ?>" class="btn btn-outline btn-sm">Login</a>
            <a href="<?= e(url('register.php')) ?>" class="btn btn-primary btn-sm">Join RePlate</a>
          <?php endif; ?>
        </div>
      </nav>
    </div>
  </header>

  <main class="page-main">
    <div class="container">
      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
          <span><?= e($flash['message']) ?></span>
          <button type="button" class="alert-close" aria-label="Dismiss alert">&times;</button>
        </div>
      <?php endif; ?>

      <?php if ($currentUser && $currentUser['user_type'] === 'ngo' && ($currentUser['verification_status'] ?? '') !== 'verified'): ?>
        <div class="alert alert-warning" role="status">
          <span>
            <strong>NGO Verification <?= e(ucfirst($currentUser['verification_status'] ?? 'pending')) ?>:</strong>
            Your organisation registration is currently <em><?= e($currentUser['verification_status'] ?? 'pending') ?></em>. Once verified by an administrator, you can submit collection requests.
          </span>
        </div>
      <?php endif; ?>
