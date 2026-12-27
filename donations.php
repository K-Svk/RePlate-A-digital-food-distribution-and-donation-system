<?php
$pageTitle = 'Available Food Donations — RePlate';
$pageScripts = ['assets/js/donations.js'];
require_once __DIR__ . '/includes/header.php';

$initialDonations = $pdo->query("
    SELECT fd.*,
           COALESCE(dp.organisation_name, u.full_name) AS donor_display
    FROM FoodDonations fd
    INNER JOIN Users u ON u.user_id = fd.donor_id
    LEFT JOIN DonorProfiles dp ON dp.user_id = u.user_id
    WHERE fd.status IN ('Available', 'Requested', 'Partially Collected')
      AND fd.remaining_quantity > 0
      AND fd.expiry_datetime > NOW()
    ORDER BY fd.created_at DESC
    LIMIT 100
")->fetchAll();
?>

<section class="page-head-bar">
  <div>
    <h1>Available Food Donations</h1>
    <p>Search and filter surplus food donations in real time by category, quantity, location, and expiry window.</p>
  </div>
  <div class="view-toggle" role="group" aria-label="View Switcher">
    <button type="button" class="btn btn-sm btn-primary active" id="viewCardsBtn">Cards</button>
    <button type="button" class="btn btn-sm btn-outline" id="viewTableBtn">Table</button>
  </div>
</section>

<!-- Dynamic Filter Bar -->
<section class="panel filter-panel">
  <form id="donationFilterForm" class="filter-grid" autocomplete="off">
    <div class="form-group">
      <label for="filterSearch">Search Food / Donor / Ref</label>
      <input type="text" id="filterSearch" name="q" class="form-control" autocomplete="off" placeholder="Search biryani, bakery, hotel...">
    </div>
    <div class="form-group">
      <label for="filterCategory">Food Category</label>
      <select id="filterCategory" name="category" class="form-control" autocomplete="off">
        <option value="all" selected>All Categories</option>
        <?php foreach (food_categories() as $cat): ?>
          <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label for="filterCity">Location / City</label>
      <input type="text" id="filterCity" name="city" class="form-control" autocomplete="off" placeholder="e.g. Bengaluru, Mumbai">
    </div>
    <div class="form-group">
      <label for="filterMinQty">Min. Available Qty</label>
      <input type="number" id="filterMinQty" name="min_qty" class="form-control" autocomplete="off" min="0" step="1" placeholder="e.g. 10">
    </div>
    <div class="form-group">
      <label for="filterExpiry">Expiry Window</label>
      <select id="filterExpiry" name="expiry" class="form-control" autocomplete="off">
        <option value="all" selected>Any Time</option>
        <option value="today">Expiring Today</option>
        <option value="24h">Within 24 Hours</option>
        <option value="48h">Within 48 Hours</option>
      </select>
    </div>
    <div class="form-group">
      <label for="filterStatus">Availability Status</label>
      <select id="filterStatus" name="status" class="form-control" autocomplete="off">
        <option value="active" selected>Active &amp; Claimable</option>
        <option value="Available">Available Only</option>
        <option value="Requested">Requested</option>
        <option value="Partially Collected">Partially Collected</option>
        <option value="Completed">Completed</option>
        <option value="Expired">Expired</option>
        <option value="all">All Listings</option>
      </select>
    </div>
    <div class="form-group">
      <label for="filterSort">Sort By</label>
      <select id="filterSort" name="sort" class="form-control" autocomplete="off">
        <option value="newest" selected>Newest First</option>
        <option value="expiry_soon">Expiring Soonest</option>
        <option value="qty_desc">Highest Quantity</option>
        <option value="qty_asc">Lowest Quantity</option>
      </select>
    </div>
    <div class="form-group filter-actions-cell">
      <button type="button" id="resetFiltersBtn" class="btn btn-outline btn-block">Reset Filters</button>
    </div>
  </form>
</section>

<div class="results-meta-bar">
  <span id="donationResultCount">Showing <?= count($initialDonations) ?> food donation<?= count($initialDonations) === 1 ? '' : 's' ?></span>
</div>

<!-- Cards Container -->
<div id="donationsCardsContainer" class="cards-grid">
  <?php if (empty($initialDonations)): ?>
    <div class="panel empty-state" style="grid-column:1/-1;">
      <h3>No Active Food Donations</h3>
      <p>No active surplus food listings are available right now.</p>
    </div>
  <?php else: ?>
    <?php foreach ($initialDonations as $d): ?>
      <article class="donation-card">
        <div class="card-media">
          <img src="<?= e(donation_image_url($d['image_path'])) ?>" alt="<?= e($d['food_name']) ?>">
          <span class="badge <?= e(status_badge_class($d['status'])) ?> card-status-pill"><?= e($d['status']) ?></span>
          <span class="card-category-pill"><?= e($d['category']) ?></span>
        </div>
        <div class="card-body">
          <div class="card-ref"><?= e($d['reference_number']) ?></div>
          <h3 class="card-title"><?= e($d['food_name']) ?></h3>
          <p class="card-meta">
            <strong>Available:</strong> <?= e(format_qty($d['remaining_quantity'], $d['unit'])) ?>
            <span class="text-muted">(of <?= e(format_qty($d['total_quantity'], $d['unit'])) ?>)</span>
          </p>
          <p class="card-meta"><strong>Donor:</strong> <?= e($d['donor_display']) ?></p>
          <p class="card-meta"><strong>Location:</strong> <?= e($d['city']) ?> — <?= e(mb_strimwidth($d['pickup_address'], 0, 48, '...')) ?></p>
          <p class="card-meta">
            <strong>Expires:</strong> <?= e(format_datetime_display($d['expiry_datetime'])) ?>
            <span class="time-chip"><?= e(time_remaining_label($d['expiry_datetime'])) ?></span>
          </p>
        </div>
        <div class="card-footer">
          <a href="<?= e(url('donation_detail.php?id=' . (int)$d['donation_id'])) ?>" class="btn btn-primary btn-sm btn-block">View &amp; Request Food</a>
        </div>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<!-- Table Container (Hidden initially, toggled by jQuery) -->
<div id="donationsTableContainer" class="panel table-panel" hidden>
  <div class="table-responsive">
    <table class="data-table">
      <thead>
        <tr>
          <th>Ref #</th>
          <th>Food Item</th>
          <th>Category</th>
          <th>Available Qty</th>
          <th>Donor</th>
          <th>Location</th>
          <th>Expires</th>
          <th>Status</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody id="donationsTableBody"></tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
