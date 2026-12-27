<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = require_login();
$pdo = get_db_connection();
sync_expired_donations($pdo);

$format = strtolower($_GET['format'] ?? 'csv');
$year   = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$month  = isset($_GET['month']) ? (int)$_GET['month'] : 0;
$status = trim($_GET['status'] ?? 'all');

$uid  = (int)$user['user_id'];
$role = $user['user_type'];

$where = ['1=1'];
$params = [];

if ($role === 'donor') {
    $where[] = 'fd.donor_id = ?';
    $params[] = $uid;
} elseif (in_array($role, ['ngo', 'recipient'], true)) {
    $where[] = 'dt.recipient_id = ?';
    $params[] = $uid;
}

if ($year > 0) {
    $where[] = ($role === 'donor' || $role === 'admin')
        ? 'YEAR(fd.created_at) = ?'
        : 'YEAR(COALESCE(dt.completed_at, dt.created_at)) = ?';
    $params[] = $year;
}
if ($month >= 1 && $month <= 12) {
    $where[] = ($role === 'donor' || $role === 'admin')
        ? 'MONTH(fd.created_at) = ?'
        : 'MONTH(COALESCE(dt.completed_at, dt.created_at)) = ?';
    $params[] = $month;
}

if ($role === 'donor' || $role === 'admin') {
    if ($status !== 'all') {
        $where[] = 'fd.status = ?';
        $params[] = $status;
    } else {
        $where[] = "fd.status <> 'Removed'";
    }
    $sql = "
        SELECT fd.reference_number, fd.food_name, fd.category,
               COALESCE(dp.organisation_name, u.full_name) AS donor_name,
               fd.total_quantity, (fd.total_quantity - fd.remaining_quantity) AS redistributed_qty,
               fd.unit, fd.city, fd.expiry_datetime, fd.status, fd.created_at
        FROM FoodDonations fd
        INNER JOIN Users u ON u.user_id = fd.donor_id
        LEFT JOIN DonorProfiles dp ON dp.user_id = u.user_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY fd.created_at DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} else {
    if ($status !== 'all') {
        $where[] = 'dt.transaction_status = ?';
        $params[] = $status;
    }
    $sql = "
        SELECT dt.transaction_code AS reference_number, fd.food_name, fd.category,
               COALESCE(dp.organisation_name, du.full_name) AS donor_name,
               dt.collected_quantity AS total_quantity, dt.collected_quantity AS redistributed_qty,
               fd.unit, fd.city, fd.expiry_datetime, dt.transaction_status AS status,
               COALESCE(dt.completed_at, dt.created_at) AS created_at
        FROM DonationTransactions dt
        INNER JOIN FoodDonations fd ON fd.donation_id = dt.donation_id
        INNER JOIN Users du ON du.user_id = dt.donor_id
        LEFT JOIN DonorProfiles dp ON dp.user_id = du.user_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY dt.created_at DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
}

$periodLabel = ($month > 0 ? date('F', mktime(0, 0, 0, $month, 1)) . ' ' : '') . ($year > 0 ? $year : 'All Years');

if ($format === 'csv') {
    $filename = 'RePlate_Report_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Reference', 'Food Item', 'Category', 'Donor', 'Quantity', 'Redistributed Qty', 'Unit', 'City', 'Expiry', 'Status', 'Date']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['reference_number'],
            $r['food_name'],
            $r['category'],
            $r['donor_name'],
            $r['total_quantity'],
            $r['redistributed_qty'],
            $r['unit'],
            $r['city'],
            $r['expiry_datetime'],
            $r['status'],
            $r['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

// Printable PDF report view
$totalRedistributed = 0;
foreach ($rows as $r) {
    $totalRedistributed += (float)$r['redistributed_qty'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>RePlate Report — <?= e($periodLabel) ?></title>
  <style>
    body { font-family: system-ui, -apple-system, sans-serif; color: #111827; margin: 24px; }
    .report-header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #14532d; padding-bottom: 14px; margin-bottom: 18px; }
    h1 { margin: 0 0 4px; color: #14532d; font-size: 22px; }
    .meta { font-size: 13px; color: #4b5563; }
    .summary { display: flex; gap: 24px; margin-bottom: 18px; background: #f3f4f6; padding: 12px 16px; border-radius: 8px; }
    .summary div strong { display: block; font-size: 18px; color: #14532d; }
    table { width: 100%; border-collapse: collapse; font-size: 12px; }
    th, td { border: 1px solid #d1d5db; padding: 8px; text-align: left; }
    th { background: #14532d; color: #ffffff; }
    .print-bar { margin-bottom: 16px; }
    .btn { background: #14532d; color: #fff; border: none; padding: 8px 16px; border-radius: 6px; cursor: pointer; font-weight: 600; }
    @media print { .print-bar { display: none; } body { margin: 0; } }
  </style>
</head>
<body>
  <div class="print-bar">
    <button type="button" class="btn" onclick="window.print()">Print / Save as PDF</button>
  </div>
  <div class="report-header">
    <div>
      <h1>RePlate — Food Redistribution Report</h1>
      <div class="meta">Period: <strong><?= e($periodLabel) ?></strong> • Generated for <?= e($user['full_name']) ?> (<?= e(role_label($role)) ?>)</div>
    </div>
    <div class="meta">Generated on <?= e(date('d M Y, h:i A')) ?></div>
  </div>
  <div class="summary">
    <div><span>Total Records</span><strong><?= count($rows) ?></strong></div>
    <div><span>Total Redistributed Quantity</span><strong><?= e(format_qty($totalRedistributed)) ?> units</strong></div>
  </div>
  <table>
    <thead>
      <tr>
        <th>Reference</th>
        <th>Food Item</th>
        <th>Category</th>
        <th>Donor</th>
        <th>Total Qty</th>
        <th>Redistributed</th>
        <th>City</th>
        <th>Status</th>
        <th>Date</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= e($r['reference_number']) ?></td>
          <td><?= e($r['food_name']) ?></td>
          <td><?= e($r['category']) ?></td>
          <td><?= e($r['donor_name']) ?></td>
          <td><?= e(format_qty($r['total_quantity'], $r['unit'])) ?></td>
          <td><?= e(format_qty($r['redistributed_qty'], $r['unit'])) ?></td>
          <td><?= e($r['city']) ?></td>
          <td><?= e($r['status']) ?></td>
          <td><?= e(format_datetime_display($r['created_at'], 'd M Y')) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</body>
</html>
