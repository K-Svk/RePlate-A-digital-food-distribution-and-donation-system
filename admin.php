<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$admin = require_role('admin');
$pageTitle = 'Administrator Portal — RePlate';
$pageScripts = ['assets/js/admin.js'];
require_once __DIR__ . '/includes/header.php';

$activeTab = $_GET['tab'] ?? 'overview';

// Summary metrics
$kpiDon = $pdo->query("
    SELECT
        COUNT(*) AS total_donations,
        SUM(CASE WHEN status IN ('Available','Requested','Partially Collected') AND expiry_datetime > NOW() THEN 1 ELSE 0 END) AS active_donations,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_donations,
        SUM(CASE WHEN status = 'Expired' THEN 1 ELSE 0 END) AS expired_donations,
        COALESCE(SUM(total_quantity - remaining_quantity), 0) AS redistributed_qty
    FROM FoodDonations
    WHERE status <> 'Removed'
")->fetch();

$kpiUsers = $pdo->query("
    SELECT
        SUM(CASE WHEN user_type = 'donor' THEN 1 ELSE 0 END) AS donors_count,
        SUM(CASE WHEN user_type = 'ngo' THEN 1 ELSE 0 END) AS ngos_count,
        SUM(CASE WHEN user_type = 'recipient' THEN 1 ELSE 0 END) AS recipients_count,
        COUNT(*) AS total_users
    FROM Users
")->fetch();

$kpiReqs = $pdo->query("
    SELECT
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_cnt,
        SUM(CASE WHEN status IN ('Approved','Completed') THEN 1 ELSE 0 END) AS successful_cnt,
        SUM(CASE WHEN status IN ('Rejected','Cancelled') THEN 1 ELSE 0 END) AS unsuccessful_cnt
    FROM CollectionRequests
")->fetch();

// NGO verification queue
$ngos = $pdo->query("
    SELECT u.user_id, u.full_name, u.email, u.phone, u.status AS account_status, u.created_at,
           rp.organisation_name, rp.organisation_type, rp.registration_number, rp.verification_doc_path, rp.verification_status, rp.verification_notes, rp.city
    FROM Users u
    INNER JOIN RecipientProfiles rp ON rp.user_id = u.user_id
    WHERE u.user_type = 'ngo'
    ORDER BY FIELD(rp.verification_status, 'pending', 'rejected', 'verified', 'not_required'), u.created_at DESC
")->fetchAll();

// All Users
$users = $pdo->query("
    SELECT u.*, dp.organisation_name AS donor_org, rp.organisation_name AS ngo_org, rp.verification_status
    FROM Users u
    LEFT JOIN DonorProfiles dp ON dp.user_id = u.user_id
    LEFT JOIN RecipientProfiles rp ON rp.user_id = u.user_id
    ORDER BY u.created_at DESC
")->fetchAll();

// All Donations
$donations = $pdo->query("
    SELECT fd.*, COALESCE(dp.organisation_name, u.full_name) AS donor_display
    FROM FoodDonations fd
    INNER JOIN Users u ON u.user_id = fd.donor_id
    LEFT JOIN DonorProfiles dp ON dp.user_id = u.user_id
    ORDER BY fd.created_at DESC
    LIMIT 100
")->fetchAll();

// All Collection Requests
$allRequests = $pdo->query("
    SELECT cr.*, fd.reference_number AS donation_ref, fd.food_name, fd.unit,
           COALESCE(dp.organisation_name, du.full_name) AS donor_display
    FROM CollectionRequests cr
    INNER JOIN FoodDonations fd ON fd.donation_id = cr.donation_id
    INNER JOIN Users du ON du.user_id = fd.donor_id
    LEFT JOIN DonorProfiles dp ON dp.user_id = du.user_id
    ORDER BY cr.requested_at DESC
    LIMIT 100
")->fetchAll();

// Complaints
$complaints = $pdo->query("
    SELECT c.*, u.full_name AS reporter_name, u.email AS reporter_email, fd.reference_number AS donation_ref
    FROM Complaints c
    INNER JOIN Users u ON u.user_id = c.reporter_id
    LEFT JOIN FoodDonations fd ON fd.donation_id = c.donation_id
    ORDER BY FIELD(c.status, 'Open', 'In Review', 'Resolved', 'Dismissed'), c.created_at DESC
")->fetchAll();
?>

<section class="page-head-bar">
  <div>
    <h1>RePlate Administrator Console</h1>
    <p>Monitor donations, verify NGO registrations, manage users, resolve complaints, and export platform reports.</p>
  </div>
  <div class="action-group">
    <a href="<?= e(url('export_report.php?format=csv&year=0&month=0&status=all')) ?>" class="btn btn-outline btn-sm">Export CSV Report</a>
    <a href="<?= e(url('export_report.php?format=pdf&year=0&month=0&status=all')) ?>" target="_blank" class="btn btn-primary btn-sm">Print PDF Report</a>
  </div>
</section>

<!-- Admin KPI Grid -->
<section class="stats-grid section-block">
  <div class="stat-card">
    <span class="stat-label">Total Food Donations</span>
    <strong class="stat-value"><?= (int)$kpiDon['total_donations'] ?></strong>
    <small class="stat-sub">Active: <?= (int)$kpiDon['active_donations'] ?> • Expired: <?= (int)$kpiDon['expired_donations'] ?></small>
  </div>
  <div class="stat-card stat-success">
    <span class="stat-label">Quantity Redistributed</span>
    <strong class="stat-value"><?= e(format_qty($kpiDon['redistributed_qty'])) ?> units</strong>
    <small class="stat-sub">Completed donations: <?= (int)$kpiDon['completed_donations'] ?></small>
  </div>
  <div class="stat-card">
    <span class="stat-label">Registered Donors</span>
    <strong class="stat-value"><?= (int)$kpiUsers['donors_count'] ?></strong>
    <small class="stat-sub">Total platform users: <?= (int)$kpiUsers['total_users'] ?></small>
  </div>
  <div class="stat-card">
    <span class="stat-label">NGOs &amp; Recipients</span>
    <strong class="stat-value"><?= (int)$kpiUsers['ngos_count'] + (int)$kpiUsers['recipients_count'] ?></strong>
    <small class="stat-sub"><?= (int)$kpiUsers['ngos_count'] ?> NGOs • <?= (int)$kpiUsers['recipients_count'] ?> Recipients</small>
  </div>
  <div class="stat-card stat-warning">
    <span class="stat-label">Collection Requests</span>
    <strong class="stat-value"><?= (int)$kpiReqs['successful_cnt'] ?> / <?= (int)$kpiReqs['unsuccessful_cnt'] ?></strong>
    <small class="stat-sub">Approved+Done / Declined+Cancelled (<?= (int)$kpiReqs['pending_cnt'] ?> pending)</small>
  </div>
</section>

<!-- Admin Tabs -->
<div class="tabs-bar" id="adminTabs">
  <button type="button" class="tab-btn <?= $activeTab === 'overview' ? 'active' : '' ?>" data-tab="overview">Overview &amp; Charts</button>
  <button type="button" class="tab-btn <?= $activeTab === 'verification' ? 'active' : '' ?>" data-tab="verification">NGO Verification</button>
  <button type="button" class="tab-btn <?= $activeTab === 'users' ? 'active' : '' ?>" data-tab="users">Manage Users</button>
  <button type="button" class="tab-btn <?= $activeTab === 'donations' ? 'active' : '' ?>" data-tab="donations">All Donations</button>
  <button type="button" class="tab-btn <?= $activeTab === 'requests' ? 'active' : '' ?>" data-tab="requests">Collection Requests</button>
  <button type="button" class="tab-btn <?= $activeTab === 'complaints' ? 'active' : '' ?>" data-tab="complaints">Complaints &amp; Issues</button>
</div>

<!-- TAB 1: Overview & Charts -->
<section class="tab-panel <?= $activeTab === 'overview' ? 'active' : '' ?>" data-tab-panel="overview">
  <div class="charts-grid">
    <div class="panel chart-card">
      <h3>Monthly Donations &amp; Redistributed Quantity</h3>
      <canvas id="monthlyChart" height="220"></canvas>
    </div>
    <div class="panel chart-card">
      <h3>Donations by Food Category</h3>
      <canvas id="categoryChart" height="220"></canvas>
    </div>
    <div class="panel chart-card">
      <h3>Collection Request Outcomes</h3>
      <canvas id="requestsChart" height="220"></canvas>
    </div>
  </div>
</section>

<!-- TAB 2: NGO Verification -->
<section class="tab-panel <?= $activeTab === 'verification' ? 'active' : '' ?>" data-tab-panel="verification">
  <div class="panel table-panel">
    <div class="panel-header">
      <h2>NGO &amp; Charitable Organisation Verification</h2>
    </div>
    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>Organisation</th>
            <th>Contact Person</th>
            <th>Registration #</th>
            <th>Document</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($ngos as $ngo): ?>
            <tr>
              <td>
                <strong><?= e($ngo['organisation_name'] ?: $ngo['full_name']) ?></strong>
                <small class="block text-muted"><?= e(ucfirst(str_replace('_', ' ', $ngo['organisation_type']))) ?> • <?= e($ngo['city'] ?: 'N/A') ?></small>
              </td>
              <td>
                <?= e($ngo['full_name']) ?>
                <small class="block text-muted"><?= e($ngo['email']) ?> • <?= e($ngo['phone']) ?></small>
              </td>
              <td><code><?= e($ngo['registration_number'] ?: 'N/A') ?></code></td>
              <td>
                <?php if (!empty($ngo['verification_doc_path'])): ?>
                  <a href="<?= e(url($ngo['verification_doc_path'])) ?>" target="_blank" class="btn btn-outline btn-xs">View Document</a>
                <?php else: ?>
                  <span class="text-muted">None</span>
                <?php endif; ?>
              </td>
              <td><span class="badge <?= e(status_badge_class($ngo['verification_status'])) ?>"><?= e(ucfirst($ngo['verification_status'])) ?></span></td>
              <td>
                <div class="action-group">
                  <?php if ($ngo['verification_status'] !== 'verified'): ?>
                    <button type="button" class="btn btn-primary btn-xs js-verify-ngo" data-id="<?= (int)$ngo['user_id'] ?>" data-decision="verified">Verify</button>
                  <?php endif; ?>
                  <?php if ($ngo['verification_status'] !== 'rejected'): ?>
                    <button type="button" class="btn btn-danger btn-xs js-verify-ngo" data-id="<?= (int)$ngo['user_id'] ?>" data-decision="rejected">Reject</button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<!-- TAB 3: Manage Users -->
<section class="tab-panel <?= $activeTab === 'users' ? 'active' : '' ?>" data-tab-panel="users">
  <div class="panel section-block">
    <div class="panel-header">
      <h2>Add New User</h2>
    </div>
    <form id="adminAddUserForm" class="filter-grid-4" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="action" value="add_user">
      <div class="form-group">
        <label>Full Name *</label>
        <input type="text" name="full_name" class="form-control" required>
      </div>
      <div class="form-group">
        <label>Email *</label>
        <input type="email" name="email" class="form-control" required>
      </div>
      <div class="form-group">
        <label>Phone *</label>
        <input type="tel" name="phone" class="form-control" required>
      </div>
      <div class="form-group">
        <label>Role *</label>
        <select name="user_type" class="form-control">
          <option value="donor">Food Donor</option>
          <option value="ngo">NGO / Charity</option>
          <option value="recipient">Recipient</option>
          <option value="admin">Administrator</option>
        </select>
      </div>
      <div class="form-group">
        <label>Organisation Name</label>
        <input type="text" name="organisation_name" class="form-control">
      </div>
      <div class="form-group">
        <label>City</label>
        <input type="text" name="city" class="form-control">
      </div>
      <div class="form-group">
        <label>Address *</label>
        <input type="text" name="address" class="form-control" required>
      </div>
      <div class="form-group">
        <label>Password (min 8) *</label>
        <input type="password" name="password" class="form-control" required>
      </div>
      <div class="form-group">
        <button type="submit" class="btn btn-primary">Create User</button>
      </div>
    </form>
  </div>

  <div class="panel table-panel">
    <div class="panel-header">
      <h2>Registered Users (<?= count($users) ?>)</h2>
    </div>
    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>ID</th>
            <th>Name / Organisation</th>
            <th>Email &amp; Phone</th>
            <th>Role</th>
            <th>Status</th>
            <th>Joined</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td>#<?= (int)$u['user_id'] ?></td>
              <td>
                <strong><?= e($u['full_name']) ?></strong>
                <?php if ($u['donor_org'] || $u['ngo_org']): ?>
                  <small class="block text-muted"><?= e($u['donor_org'] ?: $u['ngo_org']) ?></small>
                <?php endif; ?>
              </td>
              <td>
                <?= e($u['email']) ?>
                <small class="block text-muted"><?= e($u['phone']) ?></small>
              </td>
              <td><span class="badge badge-neutral"><?= e(role_label($u['user_type'])) ?></span></td>
              <td><span class="badge <?= e(status_badge_class($u['status'])) ?>"><?= e(ucfirst($u['status'])) ?></span></td>
              <td><?= e(format_datetime_display($u['created_at'], 'd M Y')) ?></td>
              <td>
                <?php if ((int)$u['user_id'] !== (int)$admin['user_id']): ?>
                  <div class="action-group">
                    <?php if ($u['status'] !== 'active'): ?>
                      <button type="button" class="btn btn-primary btn-xs js-user-status" data-id="<?= (int)$u['user_id'] ?>" data-status="active">Activate</button>
                    <?php endif; ?>
                    <?php if ($u['status'] !== 'suspended'): ?>
                      <button type="button" class="btn btn-danger btn-xs js-user-status" data-id="<?= (int)$u['user_id'] ?>" data-status="suspended">Suspend</button>
                    <?php endif; ?>
                  </div>
                <?php else: ?>
                  <span class="text-muted">Current Admin</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<!-- TAB 4: All Donations -->
<section class="tab-panel <?= $activeTab === 'donations' ? 'active' : '' ?>" data-tab-panel="donations">
  <div class="panel table-panel">
    <div class="panel-header">
      <h2>All Food Donation Listings</h2>
    </div>
    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>Ref #</th>
            <th>Food Item</th>
            <th>Donor</th>
            <th>Remaining / Total</th>
            <th>Expiry</th>
            <th>Status</th>
            <th>Moderation</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($donations as $d): ?>
            <tr>
              <td><code><?= e($d['reference_number']) ?></code></td>
              <td>
                <a href="<?= e(url('donation_detail.php?id=' . (int)$d['donation_id'])) ?>"><strong><?= e($d['food_name']) ?></strong></a>
                <small class="block text-muted"><?= e($d['category']) ?> • <?= e($d['city']) ?></small>
              </td>
              <td><?= e($d['donor_display']) ?></td>
              <td><?= e(format_qty($d['remaining_quantity'], $d['unit'])) ?> / <?= e(format_qty($d['total_quantity'], $d['unit'])) ?></td>
              <td><?= e(format_datetime_display($d['expiry_datetime'])) ?></td>
              <td><span class="badge <?= e(status_badge_class($d['status'])) ?>"><?= e($d['status']) ?></span></td>
              <td>
                <?php if ($d['status'] !== 'Removed' && $d['status'] !== 'Completed'): ?>
                  <button type="button" class="btn btn-danger btn-xs js-admin-remove-donation" data-id="<?= (int)$d['donation_id'] ?>" data-ref="<?= e($d['reference_number']) ?>">Remove Listing</button>
                <?php else: ?>
                  <span class="text-muted">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<!-- TAB 5: Collection Requests -->
<section class="tab-panel <?= $activeTab === 'requests' ? 'active' : '' ?>" data-tab-panel="requests">
  <div class="panel table-panel">
    <div class="panel-header">
      <h2>All Collection Requests</h2>
    </div>
    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>Request Ref</th>
            <th>Donation</th>
            <th>Donor</th>
            <th>Requester / NGO</th>
            <th>Qty</th>
            <th>Preferred Pickup</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($allRequests as $r): ?>
            <tr>
              <td><code><?= e($r['reference_number']) ?></code></td>
              <td><strong><?= e($r['food_name']) ?></strong> <small class="block text-muted"><?= e($r['donation_ref']) ?></small></td>
              <td><?= e($r['donor_display']) ?></td>
              <td><?= e($r['organisation_or_recipient_name']) ?> <small class="block text-muted"><?= e($r['contact_number']) ?></small></td>
              <td><?= e(format_qty($r['requested_quantity'], $r['unit'])) ?></td>
              <td><?= e(format_datetime_display($r['preferred_pickup_datetime'])) ?></td>
              <td><span class="badge <?= e(status_badge_class($r['status'])) ?>"><?= e($r['status']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<!-- TAB 6: Complaints -->
<section class="tab-panel <?= $activeTab === 'complaints' ? 'active' : '' ?>" data-tab-panel="complaints">
  <div class="panel table-panel">
    <div class="panel-header">
      <h2>Reported Issues &amp; Complaints</h2>
    </div>
    <?php if (empty($complaints)): ?>
      <p class="empty-note">No complaints or reported issues yet.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Ticket</th>
              <th>Reporter</th>
              <th>Category &amp; Subject</th>
              <th>Description</th>
              <th>Status</th>
              <th>Resolve / Update</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($complaints as $c): ?>
              <tr>
                <td><code><?= e($c['ticket_number']) ?></code></td>
                <td><?= e($c['reporter_name']) ?> <small class="block text-muted"><?= e($c['reporter_email']) ?></small></td>
                <td>
                  <strong><?= e($c['subject']) ?></strong>
                  <small class="block text-muted"><?= e($c['category']) ?><?= $c['donation_ref'] ? ' • ' . e($c['donation_ref']) : '' ?></small>
                </td>
                <td><?= e(mb_strimwidth($c['description'], 0, 120, '...')) ?></td>
                <td><span class="badge <?= e(status_badge_class($c['status'])) ?>"><?= e($c['status']) ?></span></td>
                <td>
                  <div class="action-group">
                    <select class="form-control form-control-sm js-complaint-status" data-id="<?= (int)$c['complaint_id'] ?>">
                      <?php foreach (['Open', 'In Review', 'Resolved', 'Dismissed'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $c['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn btn-primary btn-xs js-save-complaint" data-id="<?= (int)$c['complaint_id'] ?>">Save</button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
