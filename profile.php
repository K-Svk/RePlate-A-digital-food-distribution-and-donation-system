<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = require_login();
$pageTitle = 'My Profile — RePlate';
$pageScripts = ['assets/js/auth.js'];
require_once __DIR__ . '/includes/header.php';

$uid = (int)$user['user_id'];

$stmt = $pdo->prepare('
    SELECT u.*,
           dp.donor_category, dp.organisation_name AS donor_org, dp.registration_number AS donor_reg, dp.default_pickup_address, dp.city AS donor_city,
           rp.organisation_name AS recipient_org, rp.organisation_type, rp.registration_number AS recipient_reg, rp.verification_doc_path, rp.verification_status, rp.verification_notes, rp.city AS recipient_city, rp.serving_capacity
    FROM Users u
    LEFT JOIN DonorProfiles dp ON dp.user_id = u.user_id
    LEFT JOIN RecipientProfiles rp ON rp.user_id = u.user_id
    WHERE u.user_id = ?
    LIMIT 1
');
$stmt->execute([$uid]);
$profile = $stmt->fetch();

$notifs = $pdo->prepare('SELECT * FROM Notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 15');
$notifs->execute([$uid]);
$notifications = $notifs->fetchAll();

// Recent role-specific history snippet
if ($user['user_type'] === 'donor') {
    $hStmt = $pdo->prepare("SELECT donation_id, reference_number, food_name, total_quantity, remaining_quantity, unit, status, created_at FROM FoodDonations WHERE donor_id = ? AND status <> 'Removed' ORDER BY created_at DESC LIMIT 5");
    $hStmt->execute([$uid]);
    $recentHistory = $hStmt->fetchAll();
} else {
    $hStmt = $pdo->prepare('
        SELECT cr.reference_number, cr.requested_quantity, cr.status, cr.requested_at, fd.food_name, fd.unit
        FROM CollectionRequests cr
        INNER JOIN FoodDonations fd ON fd.donation_id = cr.donation_id
        WHERE cr.recipient_id = ?
        ORDER BY cr.requested_at DESC LIMIT 5
    ');
    $hStmt->execute([$uid]);
    $recentHistory = $hStmt->fetchAll();
}
?>

<section class="page-head-bar">
  <div>
    <h1>User Profile &amp; Account Settings</h1>
    <p>Manage your personal details, organisation information, password, and notification inbox.</p>
  </div>
  <span class="badge <?= e(status_badge_class($profile['status'])) ?>">Account: <?= e(ucfirst($profile['status'])) ?></span>
</section>

<div class="profile-grid">
  <!-- Update Profile Form -->
  <section class="panel">
    <div class="panel-header">
      <h2>Profile Information</h2>
      <span class="badge badge-neutral"><?= e(role_label($profile['user_type'])) ?></span>
    </div>

    <?php if ($profile['user_type'] === 'ngo'): ?>
      <div class="alert alert-<?= $profile['verification_status'] === 'verified' ? 'success' : ($profile['verification_status'] === 'rejected' ? 'danger' : 'warning') ?>">
        <span>
          <strong>NGO Verification Status:</strong> <?= e(ucfirst($profile['verification_status'])) ?>
          <?php if (!empty($profile['verification_notes'])): ?>
            — <?= e($profile['verification_notes']) ?>
          <?php endif; ?>
        </span>
      </div>
    <?php endif; ?>

    <div id="profileFeedback" class="form-feedback" hidden></div>

    <form id="profileForm" method="POST" action="<?= e(url('api/profile_api.php')) ?>" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="action" value="update_profile">

      <div class="form-grid-2">
        <div class="form-group">
          <label for="profFullName">Full Name <span class="req">*</span></label>
          <input type="text" id="profFullName" name="full_name" class="form-control" value="<?= e($profile['full_name']) ?>" required>
          <small class="field-error"></small>
        </div>

        <div class="form-group">
          <label for="profEmail">Email ID (Read-only)</label>
          <input type="email" id="profEmail" class="form-control" value="<?= e($profile['email']) ?>" disabled>
        </div>

        <div class="form-group">
          <label for="profPhone">Mobile Number <span class="req">*</span></label>
          <input type="tel" id="profPhone" name="phone" class="form-control" value="<?= e($profile['phone']) ?>" required>
          <small class="field-error"></small>
        </div>

        <div class="form-group">
          <label for="profCity">City</label>
          <input type="text" id="profCity" name="city" class="form-control" value="<?= e($profile['donor_city'] ?? $profile['recipient_city'] ?? '') ?>">
        </div>

        <div class="form-group form-span-2">
          <label for="profAddress">Address <span class="req">*</span></label>
          <textarea id="profAddress" name="address" class="form-control" rows="2" required><?= e($profile['address']) ?></textarea>
          <small class="field-error"></small>
        </div>

        <?php if ($profile['user_type'] === 'donor'): ?>
          <div class="form-group">
            <label for="profDonorCat">Donor Category</label>
            <select id="profDonorCat" name="donor_category" class="form-control">
              <?php foreach (['restaurant' => 'Restaurant / Cafe', 'hotel' => 'Hotel / Catering', 'supermarket' => 'Supermarket', 'event_organiser' => 'Event Organiser', 'individual' => 'Individual'] as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= ($profile['donor_category'] ?? '') === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="profOrgName">Organisation / Venue Name</label>
            <input type="text" id="profOrgName" name="organisation_name" class="form-control" value="<?= e($profile['donor_org'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label for="profRegNum">Business / FSSAI Reg. Number</label>
            <input type="text" id="profRegNum" name="registration_number" class="form-control" value="<?= e($profile['donor_reg'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label for="profDefaultPickup">Default Pickup Address</label>
            <input type="text" id="profDefaultPickup" name="default_pickup_address" class="form-control" value="<?= e($profile['default_pickup_address'] ?? $profile['address']) ?>">
          </div>
        <?php elseif (in_array($profile['user_type'], ['ngo', 'recipient'], true)): ?>
          <div class="form-group">
            <label for="profOrgName">Organisation Name</label>
            <input type="text" id="profOrgName" name="organisation_name" class="form-control" value="<?= e($profile['recipient_org'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label for="profCapacity">Daily Serving Capacity</label>
            <input type="number" id="profCapacity" name="serving_capacity" class="form-control" min="1" value="<?= e((string)($profile['serving_capacity'] ?? '')) ?>">
          </div>
        <?php endif; ?>
      </div>

      <button type="submit" class="btn btn-primary" id="saveProfileBtn">Update Profile</button>
    </form>
  </section>

  <!-- Right Column: Security + Notifications -->
  <div class="stack-col">
    <section class="panel">
      <h2>Change Password</h2>
      <div id="passwordFeedback" class="form-feedback" hidden></div>
      <form id="passwordForm" method="POST" action="<?= e(url('api/profile_api.php')) ?>" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="action" value="change_password">

        <div class="form-group">
          <label for="currPass">Current Password <span class="req">*</span></label>
          <input type="password" id="currPass" name="current_password" class="form-control" required>
        </div>
        <div class="form-group">
          <label for="newPass">New Password (min 8 chars) <span class="req">*</span></label>
          <input type="password" id="newPass" name="new_password" class="form-control" required>
        </div>
        <div class="form-group">
          <label for="confNewPass">Confirm New Password <span class="req">*</span></label>
          <input type="password" id="confNewPass" name="confirm_password" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-outline">Update Password</button>
      </form>
    </section>

    <section class="panel">
      <div class="panel-header">
        <h2>Notifications</h2>
        <?php if ($unreadCount > 0): ?>
          <button type="button" class="btn btn-outline btn-xs" id="markNotificationsBtn">Mark All Read</button>
        <?php endif; ?>
      </div>
      <?php if (empty($notifications)): ?>
        <p class="empty-note">No notifications recorded.</p>
      <?php else: ?>
        <ul class="notification-list compact">
          <?php foreach ($notifications as $n): ?>
            <li class="notification-item <?= (int)$n['is_read'] === 0 ? 'unread' : '' ?>">
              <div class="notif-body">
                <strong><?= e($n['title']) ?></strong>
                <p><?= e($n['message']) ?></p>
                <small><?= e(format_datetime_display($n['created_at'])) ?></small>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>
</div>

<!-- Recent Activity Summary -->
<section class="panel section-block">
  <div class="panel-header">
    <h2><?= $user['user_type'] === 'donor' ? 'My Recent Food Donations' : 'My Recent Collection Requests' ?></h2>
    <a href="<?= e(url('history.php')) ?>" class="btn btn-outline btn-sm">Full History &amp; Reports &rarr;</a>
  </div>
  <?php if (empty($recentHistory)): ?>
    <p class="empty-note">No recent records found.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>Reference</th>
            <th>Food Item</th>
            <th>Quantity</th>
            <th>Status</th>
            <th>Date</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentHistory as $h): ?>
            <tr>
              <td><code><?= e($h['reference_number']) ?></code></td>
              <td><strong><?= e($h['food_name']) ?></strong></td>
              <td>
                <?php if (isset($h['total_quantity'])): ?>
                  <?= e(format_qty($h['remaining_quantity'], $h['unit'])) ?> / <?= e(format_qty($h['total_quantity'], $h['unit'])) ?>
                <?php else: ?>
                  <?= e(format_qty($h['requested_quantity'], $h['unit'])) ?>
                <?php endif; ?>
              </td>
              <td><span class="badge <?= e(status_badge_class($h['status'])) ?>"><?= e($h['status']) ?></span></td>
              <td><?= e(format_datetime_display($h['created_at'] ?? $h['requested_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
