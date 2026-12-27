<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (!is_logged_in()) {
    header('Location: ' . url('register.php'));
    exit;
}

$pageTitle = 'RePlate — Dashboard & Surplus Food Rescue';
require_once __DIR__ . '/includes/header.php';

// Global platform metrics
$globalStats = $pdo->query("
    SELECT
        COUNT(*) AS total_donations,
        SUM(CASE WHEN status IN ('Available','Requested','Partially Collected') AND remaining_quantity > 0 AND expiry_datetime > NOW() THEN 1 ELSE 0 END) AS available_donations,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_donations,
        SUM(CASE WHEN status = 'Expired' THEN 1 ELSE 0 END) AS expired_donations,
        COALESCE(SUM(total_quantity - remaining_quantity), 0) AS total_redistributed_qty
    FROM FoodDonations
    WHERE status <> 'Removed'
")->fetch();

$pendingRequestsCount = (int)$pdo->query("SELECT COUNT(*) FROM CollectionRequests WHERE status = 'Pending'")->fetchColumn();
$completedTxCount = (int)$pdo->query("SELECT COUNT(*) FROM DonationTransactions WHERE transaction_status = 'Completed'")->fetchColumn();

// Role-specific metrics & notifications
$roleStats = null;
$notifications = [];
$recentActivity = [];

if ($currentUser) {
    $uid = (int)$currentUser['user_id'];
    $notifStmt = $pdo->prepare('SELECT * FROM Notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 6');
    $notifStmt->execute([$uid]);
    $notifications = $notifStmt->fetchAll();

    if ($currentUser['user_type'] === 'donor') {
        $stmt = $pdo->prepare("
            SELECT
                COUNT(*) AS my_total,
                SUM(CASE WHEN status IN ('Available','Requested','Partially Collected') AND expiry_datetime > NOW() THEN 1 ELSE 0 END) AS my_active,
                SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS my_completed,
                SUM(CASE WHEN status = 'Expired' THEN 1 ELSE 0 END) AS my_expired,
                COALESCE(SUM(total_quantity - remaining_quantity), 0) AS my_redistributed
            FROM FoodDonations
            WHERE donor_id = ? AND status <> 'Removed'
        ");
        $stmt->execute([$uid]);
        $roleStats = $stmt->fetch();

        $reqCntStmt = $pdo->prepare("
            SELECT COUNT(*) FROM CollectionRequests cr
            INNER JOIN FoodDonations fd ON fd.donation_id = cr.donation_id
            WHERE fd.donor_id = ? AND cr.status = 'Pending'
        ");
        $reqCntStmt->execute([$uid]);
        $roleStats['my_pending_requests'] = (int)$reqCntStmt->fetchColumn();
    } elseif (in_array($currentUser['user_type'], ['ngo', 'recipient'], true)) {
        $stmt = $pdo->prepare("
            SELECT
                COUNT(*) AS my_requests,
                SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS my_pending,
                SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) AS my_approved,
                SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS my_completed,
                COALESCE(SUM(CASE WHEN status IN ('Approved','Completed') THEN requested_quantity ELSE 0 END), 0) AS my_claimed_qty
            FROM CollectionRequests
            WHERE recipient_id = ?
        ");
        $stmt->execute([$uid]);
        $roleStats = $stmt->fetch();
    }
}

// Recently added food donations
$recentDonations = $pdo->query("
    SELECT fd.*, u.full_name AS donor_name, dp.organisation_name AS donor_org
    FROM FoodDonations fd
    INNER JOIN Users u ON u.user_id = fd.donor_id
    LEFT JOIN DonorProfiles dp ON dp.user_id = u.user_id
    WHERE fd.status <> 'Removed'
    ORDER BY fd.created_at DESC
    LIMIT 6
")->fetchAll();
?>

<section class="hero-banner">
  <div class="hero-content">
    <span class="hero-eyebrow">Zero Waste • Community Redistribution</span>
    <?php if ($currentUser): ?>
      <h1>Welcome back, <?= e($currentUser['full_name']) ?></h1>
      <p>
        <?php if ($currentUser['user_type'] === 'donor'): ?>
          List surplus meals, review collection requests from verified NGOs and recipients, and track every handover from kitchen to community.
        <?php elseif ($currentUser['user_type'] === 'admin'): ?>
          Monitor RePlate operations, verify charitable organisations, oversee food safety listings, and review redistribution analytics.
        <?php else: ?>
          Browse fresh surplus food donations nearby, submit collection requests, and confirm safe pickups in real time.
        <?php endif; ?>
      </p>
      <div class="hero-actions">
        <?php if ($currentUser['user_type'] === 'donor'): ?>
          <a href="<?= e(url('add_donation.php')) ?>" class="btn btn-accent">+ Add Food Donation</a>
          <a href="<?= e(url('requests.php')) ?>" class="btn btn-light">Review Requests</a>
        <?php elseif ($currentUser['user_type'] === 'admin'): ?>
          <a href="<?= e(url('admin.php')) ?>" class="btn btn-accent">Open Admin Portal</a>
          <a href="<?= e(url('history.php')) ?>" class="btn btn-light">View Reports</a>
        <?php else: ?>
          <a href="<?= e(url('donations.php')) ?>" class="btn btn-accent">Browse Available Food</a>
          <a href="<?= e(url('tracking.php')) ?>" class="btn btn-light">Track My Pickups</a>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <h1>Turn Surplus Food Into Shared Meals</h1>
      <p>
        RePlate connects restaurants, hotels, supermarkets, event organisers, and households with verified NGOs and recipients to rescue edible surplus food before it goes to waste.
      </p>
      <div class="hero-actions">
        <a href="<?= e(url('donations.php')) ?>" class="btn btn-accent">Explore Available Donations</a>
        <a href="<?= e(url('register.php')) ?>" class="btn btn-light">Register as Donor or NGO</a>
      </div>
    <?php endif; ?>
  </div>
  <div class="hero-highlight-card">
    <div class="highlight-stat">
      <span class="highlight-num"><?= e(format_qty($globalStats['total_redistributed_qty'] ?? 0)) ?></span>
      <span class="highlight-label">Units of Food Redistributed</span>
    </div>
    <div class="highlight-divider"></div>
    <div class="highlight-stat">
      <span class="highlight-num"><?= (int)$completedTxCount ?></span>
      <span class="highlight-label">Successful Distributions</span>
    </div>
  </div>
</section>

<!-- Dashboard KPI Summary -->
<section class="section-block">
  <div class="section-head">
    <h2><?= $currentUser ? 'Dashboard Summary' : 'Live Platform Impact' ?></h2>
    <span class="text-muted">Real-time data synced with MySQL</span>
  </div>

  <?php if ($currentUser && $currentUser['user_type'] === 'donor' && $roleStats): ?>
    <div class="stats-grid">
      <div class="stat-card">
        <span class="stat-label">My Total Listings</span>
        <strong class="stat-value"><?= (int)$roleStats['my_total'] ?></strong>
        <small class="stat-sub">Global total: <?= (int)$globalStats['total_donations'] ?></small>
      </div>
      <div class="stat-card stat-success">
        <span class="stat-label">Active Listings</span>
        <strong class="stat-value"><?= (int)$roleStats['my_active'] ?></strong>
        <small class="stat-sub">Platform available: <?= (int)$globalStats['available_donations'] ?></small>
      </div>
      <div class="stat-card stat-warning">
        <span class="stat-label">Pending Requests</span>
        <strong class="stat-value"><?= (int)$roleStats['my_pending_requests'] ?></strong>
        <small class="stat-sub"><a href="<?= e(url('requests.php')) ?>">Review incoming requests</a></small>
      </div>
      <div class="stat-card">
        <span class="stat-label">Completed Donations</span>
        <strong class="stat-value"><?= (int)$roleStats['my_completed'] ?></strong>
        <small class="stat-sub">Qty redistributed: <?= e(format_qty($roleStats['my_redistributed'])) ?> units</small>
      </div>
      <div class="stat-card stat-danger">
        <span class="stat-label">Expired Listings</span>
        <strong class="stat-value"><?= (int)$roleStats['my_expired'] ?></strong>
        <small class="stat-sub">Platform expired: <?= (int)$globalStats['expired_donations'] ?></small>
      </div>
    </div>
  <?php elseif ($currentUser && in_array($currentUser['user_type'], ['ngo', 'recipient'], true) && $roleStats): ?>
    <div class="stats-grid">
      <div class="stat-card stat-success">
        <span class="stat-label">Available Donations Now</span>
        <strong class="stat-value"><?= (int)$globalStats['available_donations'] ?></strong>
        <small class="stat-sub"><a href="<?= e(url('donations.php')) ?>">Browse &amp; request food</a></small>
      </div>
      <div class="stat-card stat-warning">
        <span class="stat-label">My Pending Requests</span>
        <strong class="stat-value"><?= (int)$roleStats['my_pending'] ?></strong>
        <small class="stat-sub">Total requests sent: <?= (int)$roleStats['my_requests'] ?></small>
      </div>
      <div class="stat-card">
        <span class="stat-label">Approved Pickups</span>
        <strong class="stat-value"><?= (int)$roleStats['my_approved'] ?></strong>
        <small class="stat-sub"><a href="<?= e(url('tracking.php')) ?>">Go to pickup tracking</a></small>
      </div>
      <div class="stat-card">
        <span class="stat-label">Completed Collections</span>
        <strong class="stat-value"><?= (int)$roleStats['my_completed'] ?></strong>
        <small class="stat-sub">Qty claimed: <?= e(format_qty($roleStats['my_claimed_qty'])) ?> units</small>
      </div>
      <div class="stat-card stat-danger">
        <span class="stat-label">Expired Listings</span>
        <strong class="stat-value"><?= (int)$globalStats['expired_donations'] ?></strong>
        <small class="stat-sub">Platform-wide expired</small>
      </div>
    </div>
  <?php else: ?>
    <div class="stats-grid">
      <div class="stat-card">
        <span class="stat-label">Total Food Donations</span>
        <strong class="stat-value"><?= (int)$globalStats['total_donations'] ?></strong>
        <small class="stat-sub">Verified listings recorded</small>
      </div>
      <div class="stat-card stat-success">
        <span class="stat-label">Available Donations</span>
        <strong class="stat-value"><?= (int)$globalStats['available_donations'] ?></strong>
        <small class="stat-sub">Ready for pickup now</small>
      </div>
      <div class="stat-card">
        <span class="stat-label">Completed Donations</span>
        <strong class="stat-value"><?= (int)$globalStats['completed_donations'] ?></strong>
        <small class="stat-sub"><?= (int)$completedTxCount ?> distributions confirmed</small>
      </div>
      <div class="stat-card stat-warning">
        <span class="stat-label">Pending Requests</span>
        <strong class="stat-value"><?= $pendingRequestsCount ?></strong>
        <small class="stat-sub">Awaiting donor approval</small>
      </div>
      <div class="stat-card stat-danger">
        <span class="stat-label">Expired Listings</span>
        <strong class="stat-value"><?= (int)$globalStats['expired_donations'] ?></strong>
        <small class="stat-sub">Auto-locked past expiry</small>
      </div>
    </div>
  <?php endif; ?>
</section>

<?php if ($currentUser): ?>
<section class="section-block two-col-dashboard">
  <div class="panel">
    <div class="panel-header">
      <h3>Recent Notifications</h3>
      <?php if ($unreadCount > 0): ?>
        <button type="button" class="btn btn-outline btn-xs" id="markNotificationsBtn">Mark All Read</button>
      <?php endif; ?>
    </div>
    <?php if (empty($notifications)): ?>
      <p class="empty-note">No notifications yet. Activity updates will appear here.</p>
    <?php else: ?>
      <ul class="notification-list">
        <?php foreach ($notifications as $n): ?>
          <li class="notification-item <?= (int)$n['is_read'] === 0 ? 'unread' : '' ?>">
            <div class="notif-body">
              <strong><?= e($n['title']) ?></strong>
              <p><?= e($n['message']) ?></p>
              <small><?= e(format_datetime_display($n['created_at'])) ?></small>
            </div>
            <?php if (!empty($n['link'])): ?>
              <a href="<?= e(url($n['link'])) ?>" class="btn btn-outline btn-xs">View</a>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div class="panel">
    <div class="panel-header">
      <h3>Quick Actions</h3>
      <span class="badge badge-neutral"><?= e(role_label($currentUser['user_type'])) ?></span>
    </div>
    <div class="quick-links-grid">
      <a href="<?= e(url('donations.php')) ?>" class="quick-link-card">
        <strong>Browse Food Listings</strong>
        <span>Search surplus meals by category, location &amp; expiry</span>
      </a>
      <?php if ($currentUser['user_type'] === 'donor'): ?>
        <a href="<?= e(url('add_donation.php')) ?>" class="quick-link-card">
          <strong>Post Surplus Food</strong>
          <span>List cooked, packaged, bakery, or produce donations</span>
        </a>
        <a href="<?= e(url('my_donations.php')) ?>" class="quick-link-card">
          <strong>Manage My Listings</strong>
          <span>Edit quantities, check status, or remove listings</span>
        </a>
      <?php endif; ?>
      <?php if (in_array($currentUser['user_type'], ['donor', 'ngo', 'recipient'], true)): ?>
        <a href="<?= e(url('requests.php')) ?>" class="quick-link-card">
          <strong>Collection Requests</strong>
          <span><?= $currentUser['user_type'] === 'donor' ? 'Approve or decline incoming requests' : 'Track your submitted pickup requests' ?></span>
        </a>
        <a href="<?= e(url('tracking.php')) ?>" class="quick-link-card">
          <strong>Handover &amp; Tracking</strong>
          <span>Confirm food handover and collection completion</span>
        </a>
      <?php endif; ?>
      <?php if ($currentUser['user_type'] === 'admin'): ?>
        <a href="<?= e(url('admin.php')) ?>" class="quick-link-card">
          <strong>Administrator Console</strong>
          <span>Verify NGOs, manage users, moderate listings &amp; reports</span>
        </a>
      <?php endif; ?>
      <a href="<?= e(url('history.php')) ?>" class="quick-link-card">
        <strong>History &amp; Reports</strong>
        <span>Export monthly/yearly CSV and PDF distribution summaries</span>
      </a>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- Recently Added Food Donations -->
<section class="section-block">
  <div class="section-head">
    <h2>Recently Added Food Donations</h2>
    <a href="<?= e(url('donations.php')) ?>" class="btn btn-outline btn-sm">View All Donations &rarr;</a>
  </div>

  <?php if (empty($recentDonations)): ?>
    <div class="panel empty-state">
      <p>No food donations have been listed yet. Check back soon or register as a donor to post surplus food!</p>
    </div>
  <?php else: ?>
    <div class="cards-grid">
      <?php foreach ($recentDonations as $don): ?>
        <?php $donorDisplay = $don['donor_org'] ?: $don['donor_name']; ?>
        <article class="donation-card">
          <div class="card-media">
            <img src="<?= e(donation_image_url($don['image_path'])) ?>" alt="<?= e($don['food_name']) ?>">
            <span class="badge <?= e(status_badge_class($don['status'])) ?> card-status-pill"><?= e($don['status']) ?></span>
            <span class="card-category-pill"><?= e($don['category']) ?></span>
          </div>
          <div class="card-body">
            <div class="card-ref"><?= e($don['reference_number']) ?></div>
            <h3 class="card-title"><?= e($don['food_name']) ?></h3>
            <p class="card-meta">
              <strong>Available:</strong> <?= e(format_qty($don['remaining_quantity'], $don['unit'])) ?>
              <span class="text-muted">(of <?= e(format_qty($don['total_quantity'], $don['unit'])) ?>)</span>
            </p>
            <p class="card-meta"><strong>Donor:</strong> <?= e($donorDisplay) ?></p>
            <p class="card-meta"><strong>Location:</strong> <?= e($don['city']) ?> — <?= e(mb_strimwidth($don['pickup_address'], 0, 48, '...')) ?></p>
            <p class="card-meta">
              <strong>Expires:</strong> <?= e(format_datetime_display($don['expiry_datetime'])) ?>
              <span class="time-chip"><?= e(time_remaining_label($don['expiry_datetime'])) ?></span>
            </p>
          </div>
          <div class="card-footer">
            <a href="<?= e(url('donation_detail.php?id=' . (int)$don['donation_id'])) ?>" class="btn btn-primary btn-sm btn-block">
              View Details<?= in_array($don['status'], ['Available', 'Requested', 'Partially Collected'], true) && (float)$don['remaining_quantity'] > 0 ? ' &amp; Request' : '' ?>
            </a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php if (!$currentUser): ?>
<section class="section-block">
  <div class="section-head">
    <h2>How RePlate Works</h2>
  </div>
  <div class="steps-grid">
    <div class="step-card">
      <span class="step-num">01</span>
      <h3>Donors List Surplus</h3>
      <p>Restaurants, hotels, supermarkets, event organisers, and individuals post safe surplus food with expiry times and pickup details.</p>
    </div>
    <div class="step-card">
      <span class="step-num">02</span>
      <h3>NGOs &amp; Recipients Request</h3>
      <p>Verified charitable organisations and registered recipients filter live listings and submit collection requests for needed quantities.</p>
    </div>
    <div class="step-card">
      <span class="step-num">03</span>
      <h3>Tracked Handover &amp; Reports</h3>
      <p>Donors approve requests, inventory adjusts atomically, and both parties confirm handover and collection for full auditability.</p>
    </div>
  </div>
</section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
