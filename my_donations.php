<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = require_role('donor');
$pageTitle = 'My Food Donations — RePlate';
$pageScripts = ['assets/js/donations.js'];
require_once __DIR__ . '/includes/header.php';

$stmt = $pdo->prepare("
    SELECT fd.*,
           (SELECT COUNT(*) FROM CollectionRequests cr WHERE cr.donation_id = fd.donation_id AND cr.status = 'Pending') AS pending_reqs
    FROM FoodDonations fd
    WHERE fd.donor_id = ? AND fd.status <> 'Removed'
    ORDER BY fd.created_at DESC
");
$stmt->execute([(int)$user['user_id']]);
$listings = $stmt->fetchAll();
?>

<section class="page-head-bar">
  <div>
    <h1>My Food Donations</h1>
    <p>View, update, or remove your surplus food listings and monitor incoming request counts.</p>
  </div>
  <a href="<?= e(url('add_donation.php')) ?>" class="btn btn-primary">+ Add Food Donation</a>
</section>

<?php if (empty($listings)): ?>
  <div class="panel empty-state">
    <h3>No Food Donations Yet</h3>
    <p>Start listing surplus food to connect with NGOs and people in need.</p>
    <a href="<?= e(url('add_donation.php')) ?>" class="btn btn-primary">Create Your First Listing</a>
  </div>
<?php else: ?>
  <div class="panel table-panel">
    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>Ref #</th>
            <th>Food Item</th>
            <th>Category</th>
            <th>Remaining / Total</th>
            <th>Expiry</th>
            <th>Status</th>
            <th>Pending Reqs</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($listings as $row): ?>
            <tr data-donation-row="<?= (int)$row['donation_id'] ?>">
              <td><code><?= e($row['reference_number']) ?></code></td>
              <td>
                <div class="table-item-cell">
                  <img src="<?= e(donation_image_url($row['image_path'])) ?>" alt="" class="table-thumb">
                  <div>
                    <strong><?= e($row['food_name']) ?></strong>
                    <small class="text-muted block"><?= e($row['city']) ?></small>
                  </div>
                </div>
              </td>
              <td><?= e($row['category']) ?></td>
              <td>
                <strong><?= e(format_qty($row['remaining_quantity'], $row['unit'])) ?></strong>
                <small class="text-muted">/ <?= e(format_qty($row['total_quantity'], $row['unit'])) ?></small>
              </td>
              <td>
                <?= e(format_datetime_display($row['expiry_datetime'])) ?>
                <small class="block text-muted"><?= e(time_remaining_label($row['expiry_datetime'])) ?></small>
              </td>
              <td><span class="badge <?= e(status_badge_class($row['status'])) ?>"><?= e($row['status']) ?></span></td>
              <td>
                <?php if ((int)$row['pending_reqs'] > 0): ?>
                  <a href="<?= e(url('requests.php')) ?>" class="badge badge-warning"><?= (int)$row['pending_reqs'] ?> Pending</a>
                <?php else: ?>
                  <span class="text-muted">0</span>
                <?php endif; ?>
              </td>
              <td>
                <div class="action-group">
                  <a href="<?= e(url('donation_detail.php?id=' . (int)$row['donation_id'])) ?>" class="btn btn-outline btn-xs">View</a>
                  <?php if (!in_array($row['status'], ['Completed', 'Removed'], true)): ?>
                    <a href="<?= e(url('edit_donation.php?id=' . (int)$row['donation_id'])) ?>" class="btn btn-outline btn-xs">Edit</a>
                    <button type="button" class="btn btn-danger btn-xs js-delete-donation" data-id="<?= (int)$row['donation_id'] ?>" data-name="<?= e($row['food_name']) ?>">Delete</button>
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
