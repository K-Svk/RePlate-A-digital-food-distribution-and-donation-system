<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = require_role('donor', 'ngo', 'recipient');
$pageTitle = 'Donation Requests — RePlate';
$pageScripts = ['assets/js/requests.js'];
require_once __DIR__ . '/includes/header.php';

$uid = (int)$user['user_id'];
$isDonor = ($user['user_type'] === 'donor');

if ($isDonor) {
    $stmt = $pdo->prepare('
        SELECT cr.*,
               fd.reference_number AS donation_ref, fd.food_name, fd.unit, fd.remaining_quantity, fd.expiry_datetime, fd.status AS donation_status,
               u.full_name AS recipient_user_name, u.email AS recipient_email, u.user_type AS recipient_role,
               rp.verification_status
        FROM CollectionRequests cr
        INNER JOIN FoodDonations fd ON fd.donation_id = cr.donation_id
        INNER JOIN Users u ON u.user_id = cr.recipient_id
        LEFT JOIN RecipientProfiles rp ON rp.user_id = u.user_id
        WHERE fd.donor_id = ?
        ORDER BY FIELD(cr.status, \'Pending\', \'Approved\', \'Completed\', \'Rejected\', \'Cancelled\'), cr.requested_at DESC
    ');
    $stmt->execute([$uid]);
} else {
    $stmt = $pdo->prepare('
        SELECT cr.*,
               fd.reference_number AS donation_ref, fd.food_name, fd.unit, fd.pickup_address, fd.city, fd.donor_contact, fd.expiry_datetime,
               u.full_name AS donor_name, dp.organisation_name AS donor_org
        FROM CollectionRequests cr
        INNER JOIN FoodDonations fd ON fd.donation_id = cr.donation_id
        INNER JOIN Users u ON u.user_id = fd.donor_id
        LEFT JOIN DonorProfiles dp ON dp.user_id = u.user_id
        WHERE cr.recipient_id = ?
        ORDER BY cr.requested_at DESC
    ');
    $stmt->execute([$uid]);
}
$requests = $stmt->fetchAll();
?>

<section class="page-head-bar">
  <div>
    <h1><?= $isDonor ? 'Incoming Collection Requests' : 'My Food Collection Requests' ?></h1>
    <p>
      <?= $isDonor
          ? 'Review incoming requests from NGOs and recipients. Approving a request deducts available inventory atomically.'
          : 'Track approval status for your requested surplus food pickups.' ?>
    </p>
  </div>
  <?php if (!$isDonor): ?>
    <a href="<?= e(url('donations.php')) ?>" class="btn btn-primary">Browse Available Food</a>
  <?php endif; ?>
</section>

<?php if (empty($requests)): ?>
  <div class="panel empty-state">
    <h3>No Collection Requests Found</h3>
    <p><?= $isDonor ? 'Incoming requests for your listed food donations will appear here.' : 'Browse available food donations and submit your first collection request.' ?></p>
  </div>
<?php else: ?>
  <div class="panel table-panel">
    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>Request Ref</th>
            <th>Food Listing</th>
            <th><?= $isDonor ? 'Requester / NGO' : 'Donor &amp; Pickup' ?></th>
            <th>Requested Qty</th>
            <th>Preferred Pickup</th>
            <th>Status</th>
            <th>Remarks / Notes</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($requests as $r): ?>
            <tr>
              <td><code><?= e($r['reference_number']) ?></code></td>
              <td>
                <a href="<?= e(url('donation_detail.php?id=' . (int)$r['donation_id'])) ?>">
                  <strong><?= e($r['food_name']) ?></strong>
                </a>
                <small class="block text-muted">Ref: <?= e($r['donation_ref']) ?></small>
              </td>
              <td>
                <?php if ($isDonor): ?>
                  <strong><?= e($r['organisation_or_recipient_name']) ?></strong>
                  <small class="block text-muted"><?= e($r['contact_number']) ?> • <?= e(role_label($r['recipient_role'])) ?></small>
                <?php else: ?>
                  <strong><?= e($r['donor_org'] ?: $r['donor_name']) ?></strong>
                  <small class="block text-muted"><?= e($r['city']) ?> • <?= e($r['donor_contact']) ?></small>
                <?php endif; ?>
              </td>
              <td><strong><?= e(format_qty($r['requested_quantity'], $r['unit'])) ?></strong></td>
              <td><?= e(format_datetime_display($r['preferred_pickup_datetime'])) ?></td>
              <td><span class="badge <?= e(status_badge_class($r['status'])) ?>"><?= e($r['status']) ?></span></td>
              <td>
                <?php if (!empty($r['additional_instructions'])): ?>
                  <small class="block"><em>Note:</em> <?= e($r['additional_instructions']) ?></small>
                <?php endif; ?>
                <?php if (!empty($r['donor_remarks'])): ?>
                  <small class="block text-muted"><em>Response:</em> <?= e($r['donor_remarks']) ?></small>
                <?php endif; ?>
              </td>
              <td>
                <div class="action-group">
                  <?php if ($isDonor && $r['status'] === 'Pending'): ?>
                    <button type="button" class="btn btn-primary btn-xs js-approve-req" data-id="<?= (int)$r['request_id'] ?>" data-ref="<?= e($r['reference_number']) ?>">Approve</button>
                    <button type="button" class="btn btn-danger btn-xs js-reject-req" data-id="<?= (int)$r['request_id'] ?>" data-ref="<?= e($r['reference_number']) ?>">Reject</button>
                  <?php elseif (!$isDonor && in_array($r['status'], ['Pending', 'Approved'], true)): ?>
                    <?php if ($r['status'] === 'Approved'): ?>
                      <a href="<?= e(url('tracking.php')) ?>" class="btn btn-primary btn-xs">Track Pickup</a>
                    <?php endif; ?>
                    <button type="button" class="btn btn-danger btn-xs js-cancel-req" data-id="<?= (int)$r['request_id'] ?>" data-ref="<?= e($r['reference_number']) ?>">Cancel</button>
                  <?php else: ?>
                    <a href="<?= e(url('tracking.php')) ?>" class="btn btn-outline btn-xs">Details</a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
