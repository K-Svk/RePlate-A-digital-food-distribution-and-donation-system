<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = get_db_connection();
sync_expired_donations($pdo);

$donationId = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('
    SELECT fd.*, u.full_name AS donor_name, u.email AS donor_email,
           dp.donor_category, dp.organisation_name AS donor_org
    FROM FoodDonations fd
    INNER JOIN Users u ON u.user_id = fd.donor_id
    LEFT JOIN DonorProfiles dp ON dp.user_id = u.user_id
    WHERE fd.donation_id = ? AND fd.status <> \'Removed\'
    LIMIT 1
');
$stmt->execute([$donationId]);
$don = $stmt->fetch();

if (!$don) {
    set_flash('error', 'Food donation listing not found.');
    header('Location: ' . url('donations.php'));
    exit;
}

$pageTitle = $don['food_name'] . ' — RePlate';
$pageScripts = ['assets/js/requests.js'];
require_once __DIR__ . '/includes/header.php';

$donorDisplay = $don['donor_org'] ?: $don['donor_name'];
$isClaimable = in_array($don['status'], ['Available', 'Requested', 'Partially Collected'], true)
    && (float)$don['remaining_quantity'] > 0
    && strtotime($don['expiry_datetime']) > time();

$canRequest = $currentUser
    && in_array($currentUser['user_type'], ['ngo', 'recipient'], true)
    && is_ngo_verified($currentUser)
    && $isClaimable;

$defaultPickup = date('Y-m-d\TH:i', min(strtotime('+1 hour'), strtotime($don['expiry_datetime']) - 900));
if (strtotime($defaultPickup) <= time()) {
    $defaultPickup = date('Y-m-d\TH:i', time() + 900);
}
$maxPickup = date('Y-m-d\TH:i', strtotime($don['expiry_datetime']));
$defaultReqName = $currentUser
    ? ($currentUser['recipient_org_name'] ?: $currentUser['full_name'])
    : '';
?>

<div class="breadcrumb-row">
  <a href="<?= e(url('donations.php')) ?>" class="btn btn-outline btn-sm">&larr; Back to Available Donations</a>
  <?php if ($currentUser): ?>
    <a href="<?= e(url('complaints.php?donation_id=' . (int)$don['donation_id'])) ?>" class="btn btn-outline btn-sm">Report Listing Issue</a>
  <?php endif; ?>
</div>

<div class="detail-layout">
  <section class="panel detail-main">
    <div class="detail-media">
      <img src="<?= e(donation_image_url($don['image_path'])) ?>" alt="<?= e($don['food_name']) ?>">
      <span class="badge <?= e(status_badge_class($don['status'])) ?> card-status-pill"><?= e($don['status']) ?></span>
    </div>

    <div class="detail-header">
      <div>
        <span class="ref-tag"><?= e($don['reference_number']) ?></span>
        <span class="badge badge-neutral"><?= e($don['category']) ?></span>
        <h1><?= e($don['food_name']) ?></h1>
      </div>
      <div class="qty-callout">
        <span>Remaining Available</span>
        <strong><?= e(format_qty($don['remaining_quantity'], $don['unit'])) ?></strong>
        <small>of <?= e(format_qty($don['total_quantity'], $don['unit'])) ?></small>
      </div>
    </div>

    <p class="detail-description"><?= nl2br(e($don['description'])) ?></p>

    <div class="detail-specs-grid">
      <div class="spec-item">
        <span>Donor</span>
        <strong><?= e($donorDisplay) ?></strong>
        <?php if (!empty($don['donor_category'])): ?>
          <small><?= e(ucwords(str_replace('_', ' ', $don['donor_category']))) ?></small>
        <?php endif; ?>
      </div>
      <div class="spec-item">
        <span>Preparation Time</span>
        <strong><?= e(format_datetime_display($don['preparation_datetime'])) ?></strong>
      </div>
      <div class="spec-item">
        <span>Expiry / Safe Before</span>
        <strong><?= e(format_datetime_display($don['expiry_datetime'])) ?></strong>
        <small class="time-chip"><?= e(time_remaining_label($don['expiry_datetime'])) ?></small>
      </div>
      <div class="spec-item">
        <span>Storage Conditions</span>
        <strong><?= e($don['storage_conditions']) ?></strong>
      </div>
      <div class="spec-item">
        <span>Pickup Location</span>
        <strong><?= e($don['city']) ?></strong>
        <small><?= e($don['pickup_address']) ?></small>
      </div>
      <div class="spec-item">
        <span>Donor Contact</span>
        <strong><?= e($don['donor_contact']) ?></strong>
      </div>
    </div>
  </section>

  <aside class="panel detail-sidebar">
    <h2>Submit Collection Request</h2>

    <?php if (!$isClaimable): ?>
      <div class="alert alert-danger">
        <span>This donation is currently <strong><?= e($don['status']) ?></strong> and cannot accept new collection requests.</span>
      </div>
    <?php elseif (!$currentUser): ?>
      <div class="alert alert-info">
        <span>Please <a href="<?= e(url('login.php')) ?>">sign in</a> as a registered NGO or Recipient to request this donation.</span>
      </div>
      <a href="<?= e(url('register.php')) ?>" class="btn btn-primary btn-block">Register as NGO / Recipient</a>
    <?php elseif ($currentUser['user_type'] === 'donor' || $currentUser['user_type'] === 'admin'): ?>
      <div class="alert alert-info">
        <span>Collection requests can only be submitted by NGO or Recipient accounts.</span>
      </div>
    <?php elseif ($currentUser['user_type'] === 'ngo' && !is_ngo_verified($currentUser)): ?>
      <div class="alert alert-warning">
        <span>Your NGO account verification is currently <strong><?= e($currentUser['verification_status'] ?? 'pending') ?></strong>. Only verified NGOs can submit collection requests.</span>
      </div>
    <?php else: ?>
      <div id="requestFeedback" class="form-feedback" hidden></div>

      <form id="collectionRequestForm" method="POST" action="<?= e(url('api/requests_api.php')) ?>" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="action" value="submit">
        <input type="hidden" name="donation_id" value="<?= (int)$don['donation_id'] ?>">
        <input type="hidden" id="maxAvailableQty" value="<?= e((string)(float)$don['remaining_quantity']) ?>">
        <input type="hidden" id="donationExpiryIso" value="<?= e($maxPickup) ?>">

        <div class="form-group">
          <label for="reqQuantity">Requested Quantity (Max <?= e(format_qty($don['remaining_quantity'], $don['unit'])) ?>) <span class="req">*</span></label>
          <input type="number" id="reqQuantity" name="requested_quantity" class="form-control" step="0.5" min="0.5" max="<?= e((string)(float)$don['remaining_quantity']) ?>" value="<?= e((string)(float)$don['remaining_quantity']) ?>" required>
          <small class="field-error"></small>
        </div>

        <div class="form-group">
          <label for="reqOrgName">Organisation / Recipient Name <span class="req">*</span></label>
          <input type="text" id="reqOrgName" name="organisation_or_recipient_name" class="form-control" value="<?= e($defaultReqName) ?>" required>
          <small class="field-error"></small>
        </div>

        <div class="form-group">
          <label for="reqContact">Contact Number <span class="req">*</span></label>
          <input type="tel" id="reqContact" name="contact_number" class="form-control" value="<?= e($currentUser['phone']) ?>" required>
          <small class="field-error"></small>
        </div>

        <div class="form-group">
          <label for="reqPickupDt">Preferred Pickup Date &amp; Time <span class="req">*</span></label>
          <input type="datetime-local" id="reqPickupDt" name="preferred_pickup_datetime" class="form-control" value="<?= e($defaultPickup) ?>" max="<?= e($maxPickup) ?>" required>
          <small class="field-error"></small>
        </div>

        <div class="form-group">
          <label for="reqInstructions">Additional Pickup Instructions</label>
          <textarea id="reqInstructions" name="additional_instructions" class="form-control" rows="3" placeholder="Vehicle info, volunteer contact, container requirements..."></textarea>
        </div>

        <button type="submit" class="btn btn-primary btn-block" id="submitRequestBtn">Submit Collection Request</button>
      </form>
    <?php endif; ?>
  </aside>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
