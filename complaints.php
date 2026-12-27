<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = require_login();
$pageTitle = 'Support & Issue Reports — RePlate';
$pageScripts = ['assets/js/requests.js'];
require_once __DIR__ . '/includes/header.php';

$preselectedDonationId = (int)($_GET['donation_id'] ?? 0);
$donations = $pdo->query("SELECT donation_id, reference_number, food_name FROM FoodDonations WHERE status <> 'Removed' ORDER BY created_at DESC LIMIT 50")->fetchAll();

$stmt = $pdo->prepare('
    SELECT c.*, fd.reference_number AS donation_ref, fd.food_name
    FROM Complaints c
    LEFT JOIN FoodDonations fd ON fd.donation_id = c.donation_id
    WHERE c.reporter_id = ?
    ORDER BY c.created_at DESC
');
$stmt->execute([(int)$user['user_id']]);
$tickets = $stmt->fetchAll();
?>

<section class="page-head-bar">
  <div>
    <h1>Report an Issue / Support Tickets</h1>
    <p>Report food quality concerns, missed pickups, misleading listings, or verification issues to RePlate administrators.</p>
  </div>
</section>

<div class="profile-grid">
  <section class="panel">
    <h2>Submit a Complaint or Issue</h2>
    <div id="complaintFeedback" class="form-feedback" hidden></div>

    <form id="complaintForm" method="POST" action="<?= e(url('api/complaints_api.php')) ?>" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="action" value="create">

      <div class="form-group">
        <label for="cmpCategory">Issue Category <span class="req">*</span></label>
        <select id="cmpCategory" name="category" class="form-control" required>
          <option value="Food Quality">Food Quality</option>
          <option value="No Show / Delay">No Show / Pickup Delay</option>
          <option value="Misleading Listing">Misleading Listing</option>
          <option value="Account / Verification">Account / Verification</option>
          <option value="Platform Issue">Platform Issue</option>
          <option value="Other">Other</option>
        </select>
      </div>

      <div class="form-group">
        <label for="cmpDonation">Related Food Listing (Optional)</label>
        <select id="cmpDonation" name="donation_id" class="form-control">
          <option value="">— None / General Issue —</option>
          <?php foreach ($donations as $d): ?>
            <option value="<?= (int)$d['donation_id'] ?>" <?= $preselectedDonationId === (int)$d['donation_id'] ? 'selected' : '' ?>>
              <?= e($d['reference_number'] . ' — ' . $d['food_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="cmpSubject">Subject <span class="req">*</span></label>
        <input type="text" id="cmpSubject" name="subject" class="form-control" placeholder="Brief summary of the issue" required>
      </div>

      <div class="form-group">
        <label for="cmpDescription">Detailed Description <span class="req">*</span></label>
        <textarea id="cmpDescription" name="description" class="form-control" rows="4" placeholder="Provide dates, references, and details so an admin can investigate..." required></textarea>
      </div>

      <button type="submit" class="btn btn-primary">Submit Issue Ticket</button>
    </form>
  </section>

  <section class="panel">
    <h2>My Submitted Tickets</h2>
    <?php if (empty($tickets)): ?>
      <p class="empty-note">You have not submitted any support tickets.</p>
    <?php else: ?>
      <div class="ticket-list">
        <?php foreach ($tickets as $t): ?>
          <div class="ticket-card">
            <div class="ticket-head">
              <code><?= e($t['ticket_number']) ?></code>
              <span class="badge <?= e(status_badge_class($t['status'])) ?>"><?= e($t['status']) ?></span>
            </div>
            <h3><?= e($t['subject']) ?></h3>
            <small class="text-muted"><?= e($t['category']) ?> • <?= e(format_datetime_display($t['created_at'])) ?></small>
            <?php if (!empty($t['donation_ref'])): ?>
              <small class="block">Related listing: <code><?= e($t['donation_ref']) ?></code> (<?= e($t['food_name']) ?>)</small>
            <?php endif; ?>
            <p><?= nl2br(e($t['description'])) ?></p>
            <?php if (!empty($t['admin_notes'])): ?>
              <div class="admin-note-box">
                <strong>Admin Response:</strong> <?= e($t['admin_notes']) ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
