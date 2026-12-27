<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = require_role('donor', 'ngo', 'recipient');
$pageTitle = 'Donation Tracking & Distribution — RePlate';
$pageScripts = ['assets/js/requests.js'];
require_once __DIR__ . '/includes/header.php';

$uid = (int)$user['user_id'];
$isDonor = ($user['user_type'] === 'donor');

$sql = '
    SELECT dt.*,
           fd.reference_number AS donation_ref, fd.food_name, fd.category, fd.unit, fd.pickup_address, fd.city, fd.expiry_datetime,
           cr.reference_number AS request_ref, cr.requested_at, cr.preferred_pickup_datetime, cr.organisation_or_recipient_name, cr.contact_number AS recipient_phone,
           du.full_name AS donor_name, du.phone AS donor_phone, dp.organisation_name AS donor_org,
           ru.full_name AS recipient_user_name, ru.email AS recipient_email
    FROM DonationTransactions dt
    INNER JOIN FoodDonations fd ON fd.donation_id = dt.donation_id
    INNER JOIN CollectionRequests cr ON cr.request_id = dt.request_id
    INNER JOIN Users du ON du.user_id = dt.donor_id
    LEFT JOIN DonorProfiles dp ON dp.user_id = du.user_id
    INNER JOIN Users ru ON ru.user_id = dt.recipient_id
    WHERE ' . ($isDonor ? 'dt.donor_id = ?' : 'dt.recipient_id = ?') . '
    ORDER BY FIELD(dt.transaction_status, \'In Progress\', \'Completed\', \'Cancelled\'), dt.created_at DESC
';
$stmt = $pdo->prepare($sql);
$stmt->execute([$uid]);
$transactions = $stmt->fetchAll();
?>

<section class="page-head-bar">
  <div>
    <h1>Donation Tracking &amp; Distribution</h1>
    <p>Track approved pickups, confirm food handover and collection, and review completed distribution summaries.</p>
  </div>
  <a href="<?= e(url('history.php')) ?>" class="btn btn-outline btn-sm">View Full History &amp; Reports</a>
</section>

<?php if (empty($transactions)): ?>
  <div class="panel empty-state">
    <h3>No Active or Completed Distributions Yet</h3>
    <p>Once a collection request is approved by a donor, a tracked distribution record appears here.</p>
  </div>
<?php else: ?>
  <div class="tracking-list">
    <?php foreach ($transactions as $tx): ?>
      <?php
        $donorDisplay = $tx['donor_org'] ?: $tx['donor_name'];
        $handoverDone = (int)$tx['donor_handover_confirmed'] === 1;
        $collectDone  = (int)$tx['recipient_collection_confirmed'] === 1;
      ?>
      <article class="panel tracking-card">
        <div class="tracking-top">
          <div>
            <span class="ref-tag"><?= e($tx['transaction_code']) ?></span>
            <span class="ref-tag">Donation: <?= e($tx['donation_ref']) ?></span>
            <span class="badge <?= e(status_badge_class($tx['transaction_status'])) ?>"><?= e($tx['transaction_status']) ?></span>
            <h2><?= e($tx['food_name']) ?> — <?= e(format_qty($tx['collected_quantity'], $tx['unit'])) ?></h2>
          </div>
          <div class="tracking-dates">
            <small><strong>Requested:</strong> <?= e(format_datetime_display($tx['requested_at'])) ?></small>
            <small><strong>Scheduled Pickup:</strong> <?= e(format_datetime_display($tx['preferred_pickup_datetime'])) ?></small>
          </div>
        </div>

        <div class="tracking-parties-grid">
          <div class="party-box">
            <h4>Donor Details</h4>
            <p><strong><?= e($donorDisplay) ?></strong></p>
            <p><?= e($tx['donor_phone']) ?></p>
            <p class="text-muted"><?= e($tx['pickup_address']) ?>, <?= e($tx['city']) ?></p>
          </div>
          <div class="party-box">
            <h4>Recipient / NGO Details</h4>
            <p><strong><?= e($tx['organisation_or_recipient_name']) ?></strong></p>
            <p><?= e($tx['recipient_phone']) ?></p>
            <p class="text-muted"><?= e($tx['recipient_email']) ?></p>
          </div>
        </div>

        <!-- Stepper Progress -->
        <div class="progress-stepper">
          <div class="step-node done">
            <span class="dot"></span>
            <div>
              <strong>Request Approved</strong>
              <small><?= e($tx['request_ref']) ?></small>
            </div>
          </div>
          <div class="step-node <?= $handoverDone ? 'done' : 'pending' ?>">
            <span class="dot"></span>
            <div>
              <strong>Donor Handover</strong>
              <small><?= $handoverDone ? e(format_datetime_display($tx['donor_confirmed_at'])) : 'Pending confirmation' ?></small>
            </div>
          </div>
          <div class="step-node <?= $collectDone ? 'done' : 'pending' ?>">
            <span class="dot"></span>
            <div>
              <strong>Recipient Collection</strong>
              <small><?= $collectDone ? e(format_datetime_display($tx['recipient_confirmed_at'])) : 'Pending confirmation' ?></small>
            </div>
          </div>
          <div class="step-node <?= $tx['transaction_status'] === 'Completed' ? 'done' : ($tx['transaction_status'] === 'Cancelled' ? 'cancelled' : 'pending') ?>">
            <span class="dot"></span>
            <div>
              <strong><?= $tx['transaction_status'] === 'Cancelled' ? 'Cancelled' : 'Distribution Completed' ?></strong>
              <small><?= $tx['completed_at'] ? e(format_datetime_display($tx['completed_at'])) : 'Awaiting both confirmations' ?></small>
            </div>
          </div>
        </div>

        <?php if (!empty($tx['summary_notes'])): ?>
          <div class="summary-notes-box">
            <strong>Distribution Notes:</strong>
            <p><?= nl2br(e($tx['summary_notes'])) ?></p>
          </div>
        <?php endif; ?>

        <div class="tracking-actions">
          <?php if ($tx['transaction_status'] === 'In Progress'): ?>
            <?php if ($isDonor && !$handoverDone): ?>
              <button type="button" class="btn btn-primary btn-sm js-confirm-handover" data-id="<?= (int)$tx['transaction_id'] ?>" data-code="<?= e($tx['transaction_code']) ?>">
                Confirm Food Handover
              </button>
            <?php elseif (!$isDonor && !$collectDone): ?>
              <button type="button" class="btn btn-primary btn-sm js-confirm-collection" data-id="<?= (int)$tx['transaction_id'] ?>" data-code="<?= e($tx['transaction_code']) ?>">
                Confirm Food Collection
              </button>
            <?php else: ?>
              <span class="text-muted">Your confirmation is recorded. Waiting for the other party to confirm.</span>
            <?php endif; ?>
          <?php elseif ($tx['transaction_status'] === 'Completed'): ?>
            <span class="summary-pill">Transaction Summary Verified &amp; Logged</span>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
