<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = require_login();
$pageTitle = 'Donation History & Reports — RePlate';
require_once __DIR__ . '/includes/header.php';

$uid = (int)$user['user_id'];
$role = $user['user_type'];

$selectedYear  = isset($_GET['year']) && $_GET['year'] !== '' ? (int)$_GET['year'] : (int)date('Y');
$selectedMonth = isset($_GET['month']) && $_GET['month'] !== '' ? (int)$_GET['month'] : 0; // 0 = all months
$selectedStatus = trim($_GET['status'] ?? 'all');

$where = ['1=1'];
$params = [];

if ($role === 'donor') {
    $where[] = 'fd.donor_id = ?';
    $params[] = $uid;
} elseif (in_array($role, ['ngo', 'recipient'], true)) {
    $where[] = 'dt.recipient_id = ?';
    $params[] = $uid;
}

if ($selectedYear > 0) {
    $where[] = ($role === 'donor' || $role === 'admin')
        ? 'YEAR(fd.created_at) = ?'
        : 'YEAR(COALESCE(dt.completed_at, dt.created_at)) = ?';
    $params[] = $selectedYear;
}
if ($selectedMonth >= 1 && $selectedMonth <= 12) {
    $where[] = ($role === 'donor' || $role === 'admin')
        ? 'MONTH(fd.created_at) = ?'
        : 'MONTH(COALESCE(dt.completed_at, dt.created_at)) = ?';
    $params[] = $selectedMonth;
}

if ($role === 'donor' || $role === 'admin') {
    if ($selectedStatus !== 'all') {
        $where[] = 'fd.status = ?';
        $params[] = $selectedStatus;
    } else {
        $where[] = "fd.status <> 'Removed'";
    }

    $sql = "
        SELECT fd.*,
               u.full_name AS donor_name, dp.organisation_name AS donor_org,
               (SELECT COUNT(*) FROM DonationTransactions dt2 WHERE dt2.donation_id = fd.donation_id AND dt2.transaction_status = 'Completed') AS completed_tx_count
        FROM FoodDonations fd
        INNER JOIN Users u ON u.user_id = fd.donor_id
        LEFT JOIN DonorProfiles dp ON dp.user_id = u.user_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY fd.created_at DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $records = $stmt->fetchAll();

    // Summary KPIs
    $totalListedQty = 0;
    $totalRedistributedQty = 0;
    $completedCnt = 0;
    $expiredCnt = 0;
    foreach ($records as $rec) {
        $totalListedQty += (float)$rec['total_quantity'];
        $totalRedistributedQty += max(0, (float)$rec['total_quantity'] - (float)$rec['remaining_quantity']);
        if ($rec['status'] === 'Completed') $completedCnt++;
        if ($rec['status'] === 'Expired') $expiredCnt++;
    }
} else {
    if ($selectedStatus !== 'all') {
        $where[] = 'dt.transaction_status = ?';
        $params[] = $selectedStatus;
    }

    $sql = "
        SELECT dt.*,
               fd.reference_number AS donation_ref, fd.food_name, fd.category, fd.unit, fd.city,
               du.full_name AS donor_name, dp.organisation_name AS donor_org,
               cr.reference_number AS request_ref
        FROM DonationTransactions dt
        INNER JOIN FoodDonations fd ON fd.donation_id = dt.donation_id
        INNER JOIN CollectionRequests cr ON cr.request_id = dt.request_id
        INNER JOIN Users du ON du.user_id = dt.donor_id
        LEFT JOIN DonorProfiles dp ON dp.user_id = du.user_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY dt.created_at DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $records = $stmt->fetchAll();

    $totalRedistributedQty = 0;
    $completedCnt = 0;
    $cancelledCnt = 0;
    foreach ($records as $rec) {
        if ($rec['transaction_status'] === 'Completed') {
            $totalRedistributedQty += (float)$rec['collected_quantity'];
            $completedCnt++;
        } elseif ($rec['transaction_status'] === 'Cancelled') {
            $cancelledCnt++;
        }
    }
}

$exportQuery = http_build_query([
    'year'   => $selectedYear,
    'month'  => $selectedMonth,
    'status' => $selectedStatus,
]);
?>

<section class="page-head-bar">
  <div>
    <h1>Donation History &amp; Reports</h1>
    <p>Generate monthly and yearly summaries, inspect completed distributions, and export CSV or printable PDF reports.</p>
  </div>
  <div class="action-group">
    <a href="<?= e(url('export_report.php?format=csv&' . $exportQuery)) ?>" class="btn btn-outline btn-sm">Export CSV</a>
    <a href="<?= e(url('export_report.php?format=pdf&' . $exportQuery)) ?>" target="_blank" class="btn btn-primary btn-sm">Export / Print PDF</a>
  </div>
</section>

<!-- Report Filter Bar -->
<section class="panel filter-panel">
  <form method="GET" action="<?= e(url('history.php')) ?>" class="filter-grid-4">
    <div class="form-group">
      <label for="repYear">Report Year</label>
      <select id="repYear" name="year" class="form-control">
        <option value="0" <?= $selectedYear === 0 ? 'selected' : '' ?>>All Years</option>
        <?php for ($y = (int)date('Y'); $y >= (int)date('Y') - 3; $y--): ?>
          <option value="<?= $y ?>" <?= $selectedYear === $y ? 'selected' : '' ?>><?= $y ?></option>
        <?php endfor; ?>
      </select>
    </div>
    <div class="form-group">
      <label for="repMonth">Report Month</label>
      <select id="repMonth" name="month" class="form-control">
        <option value="0" <?= $selectedMonth === 0 ? 'selected' : '' ?>>Full Year (All Months)</option>
        <?php for ($m = 1; $m <= 12; $m++): ?>
          <option value="<?= $m ?>" <?= $selectedMonth === $m ? 'selected' : '' ?>><?= e(date('F', mktime(0, 0, 0, $m, 1))) ?></option>
        <?php endfor; ?>
      </select>
    </div>
    <div class="form-group">
      <label for="repStatus">Status Filter</label>
      <select id="repStatus" name="status" class="form-control">
        <option value="all" <?= $selectedStatus === 'all' ? 'selected' : '' ?>>All Statuses</option>
        <?php if ($role === 'donor' || $role === 'admin'): ?>
          <?php foreach (['Available', 'Requested', 'Partially Collected', 'Completed', 'Expired'] as $st): ?>
            <option value="<?= e($st) ?>" <?= $selectedStatus === $st ? 'selected' : '' ?>><?= e($st) ?></option>
          <?php endforeach; ?>
        <?php else: ?>
          <?php foreach (['Completed', 'In Progress', 'Cancelled'] as $st): ?>
            <option value="<?= e($st) ?>" <?= $selectedStatus === $st ? 'selected' : '' ?>><?= e($st) ?></option>
          <?php endforeach; ?>
        <?php endif; ?>
      </select>
    </div>
    <div class="form-group filter-actions-cell">
      <button type="submit" class="btn btn-primary btn-block">Generate Report</button>
    </div>
  </form>
</section>

<!-- Summary Metrics -->
<section class="stats-grid section-block">
  <div class="stat-card">
    <span class="stat-label">Records Matched</span>
    <strong class="stat-value"><?= count($records) ?></strong>
  </div>
  <div class="stat-card stat-success">
    <span class="stat-label">Total Food Redistributed</span>
    <strong class="stat-value"><?= e(format_qty($totalRedistributedQty)) ?> units</strong>
  </div>
  <div class="stat-card">
    <span class="stat-label">Completed</span>
    <strong class="stat-value"><?= (int)$completedCnt ?></strong>
  </div>
  <?php if ($role === 'donor' || $role === 'admin'): ?>
    <div class="stat-card stat-danger">
      <span class="stat-label">Expired</span>
      <strong class="stat-value"><?= (int)$expiredCnt ?></strong>
    </div>
  <?php else: ?>
    <div class="stat-card stat-danger">
      <span class="stat-label">Cancelled</span>
      <strong class="stat-value"><?= (int)($cancelledCnt ?? 0) ?></strong>
    </div>
  <?php endif; ?>
</section>

<!-- History Table -->
<section class="panel table-panel">
  <?php if (empty($records)): ?>
    <div class="empty-state">
      <p>No records found for the selected reporting period and filters.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <?php if ($role === 'donor' || $role === 'admin'): ?>
            <tr>
              <th>Ref #</th>
              <th>Food Item</th>
              <th>Category</th>
              <th>Donor</th>
              <th>Listed / Redistributed</th>
              <th>Date Listed</th>
              <th>Expiry</th>
              <th>Status</th>
              <th>Details</th>
            </tr>
          <?php else: ?>
            <tr>
              <th>Tracking Code</th>
              <th>Donation Ref</th>
              <th>Food Item</th>
              <th>Donor</th>
              <th>Collected Qty</th>
              <th>Completed / Updated</th>
              <th>Status</th>
              <th>Details</th>
            </tr>
          <?php endif; ?>
        </thead>
        <tbody>
          <?php foreach ($records as $rec): ?>
            <?php if ($role === 'donor' || $role === 'admin'): ?>
              <?php $redist = max(0, (float)$rec['total_quantity'] - (float)$rec['remaining_quantity']); ?>
              <tr>
                <td><code><?= e($rec['reference_number']) ?></code></td>
                <td><strong><?= e($rec['food_name']) ?></strong></td>
                <td><?= e($rec['category']) ?></td>
                <td><?= e($rec['donor_org'] ?: $rec['donor_name']) ?></td>
                <td>
                  <?= e(format_qty($rec['total_quantity'], $rec['unit'])) ?>
                  <small class="block text-muted">Redistributed: <?= e(format_qty($redist, $rec['unit'])) ?></small>
                </td>
                <td><?= e(format_datetime_display($rec['created_at'], 'd M Y')) ?></td>
                <td><?= e(format_datetime_display($rec['expiry_datetime'])) ?></td>
                <td><span class="badge <?= e(status_badge_class($rec['status'])) ?>"><?= e($rec['status']) ?></span></td>
                <td><a href="<?= e(url('donation_detail.php?id=' . (int)$rec['donation_id'])) ?>" class="btn btn-outline btn-xs">View</a></td>
              </tr>
            <?php else: ?>
              <tr>
                <td><code><?= e($rec['transaction_code']) ?></code></td>
                <td><code><?= e($rec['donation_ref']) ?></code></td>
                <td><strong><?= e($rec['food_name']) ?></strong> <small class="text-muted">(<?= e($rec['category']) ?>)</small></td>
                <td><?= e($rec['donor_org'] ?: $rec['donor_name']) ?></td>
                <td><strong><?= e(format_qty($rec['collected_quantity'], $rec['unit'])) ?></strong></td>
                <td><?= e(format_datetime_display($rec['completed_at'] ?: $rec['created_at'])) ?></td>
                <td><span class="badge <?= e(status_badge_class($rec['transaction_status'])) ?>"><?= e($rec['transaction_status']) ?></span></td>
                <td><a href="<?= e(url('tracking.php')) ?>" class="btn btn-outline btn-xs">Summary</a></td>
              </tr>
            <?php endif; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
